<?php
/**
 * Calendar module for Edit Flow.
 *
 * This class displays an editorial calendar for viewing upcoming and past content at a glance.
 *
 * @package EditFlow
 */

if ( ! class_exists( 'EF_Calendar' ) ) {

	/**
	 * Calendar module class.
	 *
	 * Displays an editorial calendar for viewing upcoming and past content at a glance.
	 */
	class EF_Calendar extends EF_Module {

		// phpcs:ignore Generic.NamingConventions.UpperCaseConstantName.ClassConstantNotUpperCase
		const usermeta_key_prefix = 'ef_calendar_';
		// phpcs:ignore Generic.NamingConventions.UpperCaseConstantName.ClassConstantNotUpperCase
		const screen_id = 'dashboard_page_calendar';

		/**
		 * Module instance.
		 *
		 * @var object
		 */
		public $module;

		/**
		 * Start date for the calendar view.
		 *
		 * @var string
		 */
		public $start_date = '';

		/**
		 * Current week number.
		 *
		 * @var int
		 */
		public $current_week = 1;

		/**
		 * Default number of weeks to show per screen.
		 *
		 * @var int
		 */
		public $total_weeks = 6;

		/**
		 * Counter of hidden posts per date square.
		 *
		 * @var int
		 */
		public $hidden = 0;

		/**
		 * Total number of posts to be shown per square before 'more' link.
		 *
		 * @var int
		 */
		public $max_visible_posts_per_date = 4;

		/**
		 * Cache for post dates.
		 *
		 * @var array
		 */
		private $post_date_cache = array();

		/**
		 * The user dropdown for editable user metadata fields, built once per request.
		 *
		 * @var string|null
		 */
		private $user_dropdown_html = null;

		/**
		 * Maximum weeks to show.
		 *
		 * @var int
		 */
		private int $max_weeks;

		/**
		 * Capability required to create posts.
		 *
		 * @var string
		 */
		private string $create_post_cap;

		/**
		 * Calendar published statuses.
		 *
		 * Same as other components but without the future status.
		 *
		 * @var array
		 */
		public $published_statuses = array(
			'publish',
			'private',
		);

		/**
		 * Construct the EF_Calendar class
		 */
		public function __construct() {
			$this->max_weeks = 12;

			$this->module_url = $this->get_module_url( __FILE__ );
			// Register the module with Edit Flow.
			$args         = array(
				'title'                 => __( 'Calendar', 'edit-flow' ),
				/* translators: %s: URL to the calendar page */
				'short_description'     => sprintf( __( 'View upcoming content in a <a href="%s">customizable calendar</a>.', 'edit-flow' ), esc_url( admin_url( 'index.php?page=calendar' ) ) ),
				'extended_description'  => __( 'Edit Flow’s calendar lets you see your posts over a customizable date range. Filter by status or click on the post title to see its details. Drag and drop posts between days to change their publication date.', 'edit-flow' ),
				'module_url'            => $this->module_url,
				'img_url'               => $this->module_url . 'lib/calendar_s128.png',
				'slug'                  => 'calendar',
				'post_type_support'     => 'ef_calendar',
				'default_options'       => array(
					'enabled'                => 'on',
					'post_types'             => array(
						'post' => 'on',
						'page' => 'off',
					),
					'quick_create_post_type' => 'post',
					'ics_subscription'       => 'off',
					'ics_secret_key'         => '',
				),
				'messages'              => array(
					'post-date-updated'   => __( 'Post date updated.', 'edit-flow' ),
					'update-error'        => __( 'There was an error updating the post. Please try again.', 'edit-flow' ),
					/* translators: %s: URL to the published post */
					'published-post-ajax' => __( "Updating the post date dynamically doesn't work for published content. Please <a href='%s'>edit the post</a>.", 'edit-flow' ),
					'key-regenerated'     => __( 'Your iCal feed URL has been regenerated. Re-copy it from Screen Options on the Calendar.', 'edit-flow' ),
					'keys-regenerated'    => __( 'The iCal feed URLs of all users on this site have been regenerated. Each user can re-copy theirs from Screen Options on the Calendar.', 'edit-flow' ),
				),
				'configure_page_cb'     => 'print_configure_view',
				'configure_link_text'   => __( 'Calendar Options', 'edit-flow' ),
				'settings_help_tab'     => array(
					'id'      => 'ef-calendar-overview',
					'title'   => __( 'Overview', 'edit-flow' ),
					// phpcs:ignore WordPress.WP.I18n.NoHtmlWrappedStrings -- HTML is intentional for help tab content.
					'content' => __( '<p>The calendar is a convenient week-by-week or month-by-month view into your content. Quickly see which stories are on track to being published on time, and which will need extra effort.</p>', 'edit-flow' ),
				),
				'settings_help_sidebar' => __( '<p><strong>For more information:</strong></p><p><a href="https://editflow.org/features/calendar/">Calendar Documentation</a></p><p><a href="https://wordpress.org/support/plugin/edit-flow/">Edit Flow Forum</a></p><p><a href="https://github.com/Automattic/Edit-Flow">Edit Flow on GitHub</a></p>', 'edit-flow' ),
			);
			$this->module = EditFlow()->register_module( 'calendar', $args );
		}

		/**
		 * Initialize all of our methods and such. Only runs if the module is active
		 *
		 * @uses add_action()
		 */
		public function init() {

			// .ics calendar subscriptions.
			add_action( 'wp_ajax_ef_calendar_ics_subscription', array( $this, 'handle_ics_subscription' ) );
			add_action( 'wp_ajax_nopriv_ef_calendar_ics_subscription', array( $this, 'handle_ics_subscription' ) );

			// A changed password retires the feed secret. Passwords change outside the admin and while
			// logged out, so these sit above the capability check.
			add_action( 'after_password_reset', array( $this, 'clear_ics_secret_after_password_reset' ) );
			add_action( 'profile_update', array( $this, 'clear_ics_secret_on_profile_update' ), 10, 2 );
			add_action( 'wp_set_password', array( $this, 'clear_ics_secret_on_set_password' ), 10, 3 );

			// Check whether the user should have the ability to view the calendar.
			$view_calendar_cap = 'ef_view_calendar';
			/**
			 * Filters the capability a user needs to use the calendar.
			 *
			 * Checked on `init`, when the Calendar menu item is added, when a user regenerates
			 * their own iCal feed secret, and when the iCal feed checks that the feed's user may
			 * still view the calendar. If the current user lacks the capability, none of the
			 * calendar's screens or AJAX handlers are registered for them, apart from the iCal
			 * feed handler. Return the same capability from every call: the checks pass no
			 * context to tell them apart.
			 *
			 * @since 0.5.1
			 *
			 * @param string $view_calendar_cap Capability name. Default 'ef_view_calendar'.
			 */
			$view_calendar_cap = apply_filters( 'ef_view_calendar_cap', $view_calendar_cap );
			if ( ! current_user_can( $view_calendar_cap ) ) {
				return false;
			}

			// Define the create-post capability from the configured quick-create post type,
			// rather than a generic 'edit_posts', so the check matches the post type actually
			// being created. Falls back to 'edit_posts' if the type isn't registered yet.
			$quick_create_type     = $this->module->options->quick_create_post_type;
			$quick_create_type_obj = get_post_type_object( $quick_create_type );
			$create_post_cap       = ( $quick_create_type_obj && ! empty( $quick_create_type_obj->cap->create_posts ) ) ? $quick_create_type_obj->cap->create_posts : 'edit_posts';
			/**
			 * Filters the capability a user needs to create posts from the calendar.
			 *
			 * Controls whether the quick-create form appears on each day and whether the
			 * quick-create AJAX request is allowed. Runs once per request, after the
			 * {@see 'ef_view_calendar_cap'} check passes.
			 *
			 * @since 0.8
			 * @since 0.11.2 A value that isn't a non-empty string is ignored, and the default is used.
			 *
			 * @param string $create_post_cap Capability name. Default the `create_posts` capability
			 *                                of the quick-create post type, or 'edit_posts' if that
			 *                                post type isn't registered.
			 */
			$filtered_create_cap = apply_filters( 'ef_calendar_create_post_cap', $create_post_cap );
			// The property is typed as a string, so anything else would be a fatal error for every calendar user.
			$this->create_post_cap = is_string( $filtered_create_cap ) && '' !== $filtered_create_cap ? $filtered_create_cap : $create_post_cap;

			add_action( 'admin_init', array( $this, 'add_screen_options_panel' ) );
			add_action( 'admin_init', array( $this, 'handle_save_screen_options' ) );

			add_action( 'admin_init', array( $this, 'register_settings' ) );
			add_action( 'admin_menu', array( $this, 'action_admin_menu' ) );
			add_action( 'admin_print_styles', array( $this, 'add_admin_styles' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

			// Ajax manipulation for the calendar.
			add_action( 'wp_ajax_ef_calendar_drag_and_drop', array( $this, 'handle_ajax_drag_and_drop' ) );

			// Ajax insert post placeholder for a specific date.
			add_action( 'wp_ajax_ef_insert_post', array( $this, 'handle_ajax_insert_post' ) );

			// Load the quick edit details for a post.
			add_action( 'wp_ajax_ef_calendar_get_quick_edit', array( $this, 'handle_ajax_get_quick_edit' ) );

			// Update metadata.
			add_action( 'wp_ajax_ef_calendar_update_metadata', array( $this, 'handle_ajax_update_metadata' ) );

			// Actions to regenerate the calendar feed secrets.
			add_action( 'admin_init', array( $this, 'handle_regenerate_calendar_feed_secret' ) );
			add_action( 'admin_init', array( $this, 'handle_regenerate_all_calendar_feed_secrets' ) );

			// Hacks to fix deficiencies in core.
			add_action( 'pre_post_update', array( $this, 'fix_post_date_on_update_part_one' ), 10, 2 );
			add_action( 'post_updated', array( $this, 'fix_post_date_on_update_part_two' ), 10, 3 );
		}

		/**
		 * Load the capabilities onto users the first time the module is run
		 *
		 * @since 0.7
		 */
		public function install() {

			// Add necessary capabilities to allow management of calendar.
			// Adds view_calendar capability from administrator to contributor.
			$calendar_roles = array(
				'administrator' => array( 'ef_view_calendar' ),
				'editor'        => array( 'ef_view_calendar' ),
				'author'        => array( 'ef_view_calendar' ),
				'contributor'   => array( 'ef_view_calendar' ),
			);

			foreach ( $calendar_roles as $role => $caps ) {
				$this->add_caps_to_role( $role, $caps );
			}
		}

		/**
		 * Upgrade our data in case we need to.
		 *
		 * @since 0.7
		 *
		 * @param string $previous_version Previous plugin version.
		 */
		public function upgrade( $previous_version ) {
			global $edit_flow;

			// Upgrade path to v0.7.
			if ( version_compare( $previous_version, '0.7', '<' ) ) {
				// Migrate whether the calendar was enabled or not and clean up old option.
				$enabled = get_option( 'edit_flow_calendar_enabled' );
				if ( $enabled ) {
					$enabled = 'on';
				} else {
					$enabled = 'off';
				}
				$edit_flow->update_module_option( $this->module->name, 'enabled', $enabled );
				delete_option( 'edit_flow_calendar_enabled' );

				// Technically we've run this code before so we don't want to auto-install new data.
				$edit_flow->update_module_option( $this->module->name, 'loaded_once', true );
			}
		}

		/**
		 * Add the calendar link underneath the "Dashboard"
		 *
		 * @uses add_submenu_page
		 */
		public function action_admin_menu() {
			/** This filter is documented in modules/calendar/calendar.php */
			add_submenu_page( 'index.php', __( 'Calendar', 'edit-flow' ), __( 'Calendar', 'edit-flow' ), apply_filters( 'ef_view_calendar_cap', 'ef_view_calendar' ), $this->module->slug, array( $this, 'view_calendar' ) );
		}

		/**
		 * Add any necessary CSS to the WordPress admin
		 *
		 * @uses wp_enqueue_style()
		 */
		public function add_admin_styles() {
			global $pagenow;
			// Only load calendar styles on the calendar page.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checking page name, not processing data.
			if ( 'index.php' === $pagenow && isset( $_GET['page'] ) && 'calendar' === $_GET['page'] ) {
				wp_enqueue_style( 'edit-flow-calendar-css', $this->module_url . 'lib/calendar.css', false, EDIT_FLOW_VERSION );

				$asset_file = EDIT_FLOW_ROOT . '/build/calendar-react.asset.php';
				$asset      = file_exists( $asset_file ) ? require $asset_file : [
					'dependencies' => [],
					'version'      => EDIT_FLOW_VERSION,
				];

				wp_enqueue_style(
					'edit-flow-calendar-react-css',
					EDIT_FLOW_URL . 'build/calendar-react.css',
					[ 'wp-components' ],
					$asset['version']
				);
				wp_style_add_data( 'edit-flow-calendar-react-css', 'rtl', 'replace' );
			}
		}

		/**
		 * Add any necessary JS to the WordPress admin
		 *
		 * @since 0.7
		 * @uses wp_enqueue_script()
		 */
		public function enqueue_admin_scripts() {
			global $pagenow;

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checking page name, not processing data.
			if ( 'index.php' === $pagenow && isset( $_GET['page'] ) && 'calendar' === $_GET['page'] ) {
				$this->enqueue_datepicker_resources();

				/**
				 * Powering the new React interface.
				 * Must be enqueued first because it registers the 'edit-flow/calendar' data store
				 * that calendar.js depends on for drag-and-drop functionality.
				 */
				$asset_file = EDIT_FLOW_ROOT . '/build/calendar-react.asset.php';
				$asset      = file_exists( $asset_file ) ? require $asset_file : [
					'dependencies' => [],
					'version'      => EDIT_FLOW_VERSION,
				];

				wp_enqueue_script(
					'edit-flow-calendar-react-js',
					EDIT_FLOW_URL . 'build/calendar-react.js',
					$asset['dependencies'],
					$asset['version'],
					true
				);
				wp_set_script_translations( 'edit-flow-calendar-react-js', 'edit-flow' );

				$js_libraries = array(
					'jquery',
					'jquery-ui-core',
					'jquery-ui-sortable',
					'jquery-ui-draggable',
					'jquery-ui-droppable',
					'wp-data',
					'edit-flow-calendar-react-js', // Required for the 'edit-flow/calendar' data store.
				);
				foreach ( $js_libraries as $js_library ) {
					wp_enqueue_script( $js_library );
				}
				wp_enqueue_script( 'edit-flow-calendar-js', $this->module_url . 'lib/calendar.js', $js_libraries, EDIT_FLOW_VERSION, true );

				$ef_cal_js_params = array(
					'can_add_posts'         => current_user_can( $this->create_post_cap ) ? 'true' : 'false',
					'error_saving_metadata' => __( 'Error saving metadata.', 'edit-flow' ),
					/* translators: %s: error message */
					'error_message'         => __( 'Error: %s', 'edit-flow' ),
				);
				wp_localize_script( 'edit-flow-calendar-js', 'ef_calendar_params', $ef_cal_js_params );

				wp_add_inline_script(
					'edit-flow-calendar-react-js',
					'var EF_CALENDAR = ' . wp_json_encode( $this->get_calendar_frontend_config() ),
					'before'
				);
			}
		}

		/**
		 * Prepare the options that need to appear in Screen Options
		 *
		 * @since 0.7
		 */
		public function generate_screen_options() {

			$output = '';

			$current_user      = wp_get_current_user();
			$args              = array(
				'action'   => 'ef_calendar_ics_subscription',
				'user'     => $current_user->user_login,
				'user_key' => $this->get_user_ics_secret( $current_user->ID ),
			);
			$subscription_link = add_query_arg( $args, admin_url( 'admin-ajax.php' ) );
			$output           .= '<br />';
			$output           .= __( 'Subscribe in iCal or Google Calendar', 'edit-flow' );
			$output           .= ':<br /><input type="text" size="100" value="' . esc_attr( $subscription_link ) . '" />';
			$output           .= '<br />' . $this->get_regenerate_link();

			return $output;
		}

		/**
		 * Get the current user's personal .ics feed secret, creating one on first use.
		 *
		 * The secret is stored per user and is independently revocable, so a leaked feed URL
		 * exposes only that user's calendar view and can be rotated without affecting anyone else.
		 *
		 * @param int $user_id The user to fetch the secret for.
		 * @return string The per-user feed secret.
		 */
		private function get_user_ics_secret( $user_id ) {
			$meta_key = self::usermeta_key_prefix . 'ics_secret';
			$secret   = (string) $this->get_user_meta( $user_id, $meta_key, true );
			if ( '' === $secret ) {
				$secret = wp_generate_password( 32, false );
				$this->update_user_meta( $user_id, $meta_key, $secret );
			}
			return $secret;
		}

		/**
		 * Get the link with which the current user regenerates their own .ics feed secret.
		 *
		 * @return string The link markup.
		 */
		private function get_regenerate_link() {
			$regenerate_url = add_query_arg( 'action', 'ef_calendar_regenerate_calendar_feed_secret', admin_url( 'index.php' ) );
			$regenerate_url = wp_nonce_url( $regenerate_url, 'ef-regenerate-ics-key' );

			return '<a href="' . esc_url( $regenerate_url ) . '">' . esc_html__( 'Regenerate calendar feed secret', 'edit-flow' ) . '</a>';
		}

		/**
		 * Clear a user's .ics feed secret. A new one is created when they next view Screen Options.
		 *
		 * User meta is shared across a multisite network, so this covers the user's feed on every site.
		 *
		 * @param int $user_id The user whose secret should be cleared.
		 */
		private function clear_user_ics_secret( $user_id ) {
			$meta_key = self::usermeta_key_prefix . 'ics_secret';
			if ( '' !== (string) $this->get_user_meta( $user_id, $meta_key, true ) ) {
				$this->update_user_meta( $user_id, $meta_key, '' );
			}
		}

		/**
		 * Clear a user's .ics feed secret when they reset their password.
		 *
		 * @param WP_User $user The user whose password was reset.
		 */
		public function clear_ics_secret_after_password_reset( $user ) {
			$this->clear_user_ics_secret( $user->ID );
		}

		/**
		 * Clear a user's .ics feed secret when a profile update changes their password.
		 *
		 * @param int     $user_id       The updated user.
		 * @param WP_User $old_user_data The user's data before the update.
		 */
		public function clear_ics_secret_on_profile_update( $user_id, $old_user_data ) {
			if ( get_userdata( $user_id )->user_pass !== $old_user_data->user_pass ) {
				$this->clear_user_ics_secret( $user_id );
			}
		}

		/**
		 * Clear a user's .ics feed secret when their password is set directly.
		 *
		 * WordPress also sets the unchanged password at login when it upgrades a hash, so a password
		 * that matches the previous hash keeps the secret.
		 *
		 * @param string       $password      The plaintext password.
		 * @param int          $user_id       The user whose password was set.
		 * @param WP_User|null $old_user_data The user's data before the change. Not passed before WordPress 6.7.
		 */
		public function clear_ics_secret_on_set_password( $password, $user_id, $old_user_data = null ) {
			if ( $old_user_data && wp_check_password( $password, $old_user_data->user_pass ) ) {
				return;
			}
			$this->clear_user_ics_secret( $user_id );
		}

		/**
		 * Add module options to the screen panel
		 *
		 * @since 0.8.3
		 */
		public function add_screen_options_panel() {
			require_once EDIT_FLOW_ROOT . '/common/php/screen-options.php';
			if ( 'on' == $this->module->options->ics_subscription ) {
				add_screen_options_panel( self::usermeta_key_prefix . 'screen_options', __( 'Calendar Options', 'edit-flow' ), array( $this, 'generate_screen_options' ), self::screen_id, false, true );
			}
		}

		/**
		 * Handle the request to save the screen options
		 *
		 * @since 0.7
		 */
		public function handle_save_screen_options() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified below.

			// Only handle screen options submissions from the current screen.
			if ( ! isset( $_POST['screen-options-apply'] ) ) {
				return;
			}

			// phpcs:enable WordPress.Security.NonceVerification.Missing

			// Nonce check.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce value passed directly to wp_verify_nonce().
			if ( ! isset( $_POST[ '_wpnonce-' . self::usermeta_key_prefix . 'screen_options' ] ) || ! wp_verify_nonce( $_POST[ '_wpnonce-' . self::usermeta_key_prefix . 'screen_options' ], 'save_settings-' . self::usermeta_key_prefix . 'screen_options' ) ) {
				wp_die( esc_html( $this->module->messages['nonce-failed'] ) );
			}

			// Get the current screen options.
			$screen_options = $this->get_screen_options();

			// Save the screen options.
			$current_user = wp_get_current_user();
			$this->update_user_meta( $current_user->ID, self::usermeta_key_prefix . 'screen_options', $screen_options );

			// Redirect after we're complete.
			$redirect_to = menu_page_url( $this->module->slug, false );
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Redirect URL is constructed internally.
			wp_redirect( $redirect_to );
			exit;
		}

		/**
		 * Handle an AJAX request from the calendar to update a post's date.
		 * Notes:
		 * - Published and private posts can't be moved; an error is returned
		 * - Scheduled ('future') posts keep their publish timestamp in sync with the new date and have
		 * their publish cron event rescheduled; one moved before the present publishes on the next cron run
		 * - Posts with a floating date keep it floating, unless the
		 * 'ef_calendar_allow_ajax_to_set_timestamp' filter is set to true
		 * - Need to respect user permissions. Editors can move all, authors can move their own, and contributors can't move at all
		 *
		 * @since 0.7
		 */
		public function handle_ajax_drag_and_drop() {
			global $wpdb;

			// Nonce check.
			if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'ef-calendar-modify' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce value passed directly to wp_verify_nonce().
				$this->print_ajax_response( 'error', $this->module->messages['nonce-failed'] );
			}

			if ( ! isset( $_POST['post_id'] ) ) {
				$this->print_ajax_response( 'error', $this->module->messages['missing-post'] );
			}

			// Check that we got a proper post.
			$post_id = (int) $_POST['post_id'];
			$post    = get_post( $post_id );
			if ( ! $post ) {
				$this->print_ajax_response( 'error', $this->module->messages['missing-post'] );
			}

			// Check that the user can modify the post.
			if ( ! $this->current_user_can_modify_post( $post ) ) {
				$this->print_ajax_response( 'error', $this->module->messages['invalid-permissions'] );
			}

			// Check that it's not yet published.
			if ( in_array( $post->post_status, $this->published_statuses ) ) {
				$this->print_ajax_response( 'error', sprintf( $this->module->messages['published-post-ajax'], get_edit_post_link( $post_id ) ) );
			}

			if ( ! isset( $_POST['next_date'] ) ) {
				$this->print_ajax_response( 'error', __( 'Missing new date.', 'edit-flow' ) );
			}

			// Check that the new date passed is a valid one.
			$next_date_full = strtotime( $_POST['next_date'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Used with strtotime() for date parsing only.
			if ( ! $next_date_full ) {
				$this->print_ajax_response( 'error', __( 'Something is wrong with the format for the new date.', 'edit-flow' ) );
			}

			// Persist the old hourstamp because we can't manipulate the exact time on the calendar.
			// Bump the last modified timestamps too.
			$existing_time = date( 'H:i:s', strtotime( $post->post_date ) );
			$new_values    = array(
				'post_date'         => date( 'Y-m-d', $next_date_full ) . ' ' . $existing_time,
				'post_modified'     => current_time( 'mysql' ),
				'post_modified_gmt' => current_time( 'mysql', 1 ),
			);

			// A concrete post_date_gmt is an explicit publish timestamp (e.g. a scheduled post) and must
			// be kept in sync with post_date: core publishes on post_date_gmt, so leaving it behind would
			// publish the post at the old time while displaying the new date.
			// A zeroed post_date_gmt is a floating date ("publish immediately"); leave it floating so that
			// moving a post on the calendar stays a planning action rather than scheduling it, unless the
			// site opts in to drag-to-schedule via the filter.
			$has_publish_timestamp = '0000-00-00 00:00:00' !== $post->post_date_gmt;
			/**
			 * Filters whether the calendar may give a post a fixed publish time.
			 *
			 * By default, a post with a floating date ("publish immediately") keeps it floating
			 * when dragged to another day, and posts created from the calendar get a floating
			 * date. Returning true sets the post's GMT date in both cases. Posts that already
			 * have a fixed publish time, such as scheduled posts, always keep it in step with
			 * the new date when dragged, whatever this filter returns.
			 *
			 * @since 0.7
			 *
			 * @param bool $allow Whether to set the publish timestamp. Default false.
			 */
			if ( $has_publish_timestamp || apply_filters( 'ef_calendar_allow_ajax_to_set_timestamp', false ) ) {
				$new_values['post_date_gmt'] = get_gmt_from_date( $new_values['post_date'] );
			}

			// We have to do SQL unfortunately because of core bugginess.
			// Note to those reading this: bug Nacin to allow us to finish the custom status API.
			// See http://core.trac.wordpress.org/ticket/18362.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Core workaround for custom status API limitations.
			$response = $wpdb->update( $wpdb->posts, $new_values, array( 'ID' => $post->ID ) );
			clean_post_cache( $post->ID );

			if ( ! $response ) {
				$this->print_ajax_response( 'error', $this->module->messages['update-error'] );
			}

			// The direct database update bypasses _future_post_hook(), so the publish_future_post cron
			// event would still fire at the old time. Reschedule it to match the new date; an event in
			// the past runs on the next cron spawn, publishing a post that was moved before the present.
			if ( 'future' === $post->post_status && isset( $new_values['post_date_gmt'] ) ) {
				wp_clear_scheduled_hook( 'publish_future_post', array( $post->ID ) );
				wp_schedule_single_event( strtotime( $new_values['post_date_gmt'] . ' GMT' ), 'publish_future_post', array( $post->ID ) );
			}

			$this->print_ajax_response( 'success', $this->module->messages['post-date-updated'] );
		}

		/**
		 * After checking that the request is valid, do an .ics file
		 *
		 * @since 0.8
		 */
		public function handle_ics_subscription() {

			// Only do .ics subscriptions when the option is active.
			if ( 'on' != $this->module->options->ics_subscription ) {
				wp_die(); // @todo Return accepted response value.
			}

			// Confirm all of the arguments are present.
			if ( ! isset( $_GET['user'], $_GET['user_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public feed with secret key validation.
				wp_die(); // @todo Return an error response.
			}

			// Resolve the feed user and validate their personal, per-user secret. The comparison
			// runs unconditionally against a real-or-dummy secret to limit username enumeration
			// via timing (best-effort: get_user_by() itself is not constant time). user_can() and
			// the query below resolve against the current blog, the desired multisite behaviour.
			$login    = sanitize_user( wp_unslash( $_GET['user'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public feed validated by per-user secret below.
			$user_key = sanitize_text_field( wp_unslash( $_GET['user_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public feed validated by per-user secret below.

			$feed_user = get_user_by( 'login', $login );
			/** This filter is documented in modules/calendar/calendar.php */
			$view_cap = apply_filters( 'ef_view_calendar_cap', 'ef_view_calendar' );

			$stored_secret = ( $feed_user && user_can( $feed_user, $view_cap ) )
				? (string) $this->get_user_meta( $feed_user->ID, self::usermeta_key_prefix . 'ics_secret', true )
				: '';
			$known_secret  = '' !== $stored_secret ? $stored_secret : str_repeat( '*', 32 );

			if ( ! hash_equals( $known_secret, $user_key ) || '' === $stored_secret ) {
				wp_die( esc_html( $this->module->messages['nonce-failed'] ) );
			}

			// Run the feed as the resolved user so the read scoping below applies to them.
			wp_set_current_user( $feed_user->ID );

			// Set up the post data to be printed. In this public feed we never honour caller-
			// supplied author/post_status filters: they are the disclosure levers. The feed is
			// scoped to the resolved user's own readable posts in get_calendar_posts_for_week().
			$post_query_args    = array();
			$calendar_filters   = $this->calendar_filters();
			$disallowed_filters = array( 'author', 'post_status' );
			foreach ( $calendar_filters as $filter ) {
				if ( in_array( $filter, $disallowed_filters, true ) ) {
					continue;
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public feed validated by per-user secret; sanitized by sanitize_filter().
				if ( isset( $_GET[ $filter ] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public feed validated by per-user secret; sanitized by sanitize_filter().
					$value = $this->sanitize_filter( $filter, $_GET[ $filter ] );
					if ( false !== $value ) {
						// The calendar query reads the post type from 'post_type', as the calendar screen passes it.
						$post_query_args[ 'cpt' === $filter ? 'post_type' : $filter ] = $value;
					}
				}
			}

			/**
			 * Filters the first day the iCal feed covers.
			 *
			 * The feed runs from this date for the number of weeks set by the
			 * {@see 'ef_calendar_total_weeks'} filter. The date is moved back to the start of
			 * its week before the query runs.
			 *
			 * @since 0.8
			 *
			 * @param string $start_date Date string that `strtotime()` can parse. Default the start
			 *                           of the current week, as Y-m-d.
			 */
			// phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Used for date calculation in calendar context.
			$this->start_date = apply_filters( 'ef_calendar_ics_subscription_start_date', $this->get_beginning_of_week( date( 'Y-m-d', current_time( 'timestamp' ) ) ) );

			/**
			 * Filters the number of weeks the calendar screen or the iCal feed covers.
			 *
			 * Runs once per calendar page load and once per feed request. Return a positive
			 * integer; it isn't limited to 12. On the calendar screen, the Previous and Next
			 * buttons still move by the user's own "Number of weeks" value, not the filtered one.
			 *
			 * @since 0.7
			 *
			 * @param int    $total_weeks Number of weeks. On the calendar screen, the user's "Number of
			 *                            weeks" filter value. In the iCal feed, 6.
			 * @param string $context     Where the calendar is shown: 'dashboard' for the calendar
			 *                            screen, 'ics_subscription' for the iCal feed.
			 */
			$this->total_weeks = apply_filters( 'ef_calendar_total_weeks', $this->total_weeks, 'ics_subscription' );

			$formatted_posts = array();
			for ( $current_week = 1; $current_week <= $this->total_weeks; $current_week++ ) {
				// We need to set the object variable for our posts_where filter.
				$this->current_week = $current_week;
				$week_posts         = $this->get_calendar_posts_for_week( $post_query_args, 'ics_subscription' );
				foreach ( $week_posts as $date => $day_posts ) {
					foreach ( $day_posts as $num => $post ) {
						$start_date      = self::ics_format_time( $post->post_date );
						$end_date        = self::ics_format_time( $post->post_date, 5 * MINUTE_IN_SECONDS );
						$last_modified   = self::ics_format_time( $post->post_modified );
						$post_status_obj = get_post_status_object( get_post_status( $post->ID ) );
						// Remove the convert chars and wptexturize filters from the title.
						remove_filter( 'the_title', 'convert_chars' );
						remove_filter( 'the_title', 'wptexturize' );

						$formatted_post = array(
							'BEGIN'         => 'VEVENT',
							'UID'           => $post->guid,
							'SUMMARY'       => $this->do_ics_escaping( apply_filters( 'the_title', $post->post_title ) ) . ' - ' . $this->do_ics_escaping( $post_status_obj->label ),
							'DTSTART'       => $start_date,
							'DTEND'         => $end_date,
							'LAST-MODIFIED' => $last_modified,
							'URL'           => get_post_permalink( $post->ID ),
						);

						// Description should include everything visible in the calendar popup.
						$information_fields            = $this->get_post_information_fields( $post );
						$formatted_post['DESCRIPTION'] = '';
						if ( ! empty( $information_fields ) ) {
							foreach ( $information_fields as $key => $values ) {
								$formatted_post['DESCRIPTION'] .= $this->do_ics_escaping( $values['label'] ) . ': ' . $this->do_ics_escaping( $values['value'] ) . '\n';
							}
							$formatted_post['DESCRIPTION'] = rtrim( $formatted_post['DESCRIPTION'] );
						}

						$formatted_post['END'] = 'VEVENT';

						// @todo Auto format any field longer than 75 bytes.

						$formatted_posts[] = $formatted_post;
					}
				}
			}

			// Other template data.
			$header = array(
				'BEGIN'   => 'VCALENDAR',
				'VERSION' => '2.0',
				'PRODID'  => '-//Edit Flow//Edit Flow ' . EDIT_FLOW_VERSION . '//EN',
			);

			$footer = array(
				'END' => 'VCALENDAR',
			);

			// Render the .ics template and set the content type.
			header( 'Content-type: text/calendar' );
			foreach ( array( $header, $formatted_posts, $footer ) as $section ) {
				foreach ( $section as $key => $value ) {
					/**
					 * This is output to text/calendar content-type
					 */
					if ( is_string( $value ) ) {
						echo $this->do_ics_line_folding( $key . ':' . $value ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					} else {
						foreach ( $value as $k => $v ) {
							echo $this->do_ics_line_folding( $k . ':' . $v ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
					}
				}
			}
			wp_die();
		}

		/**
		 * Perform line folding according to RFC 5545.
		 *
		 * @param string $line The line without trailing CRLF.
		 * @return string The line after line-folding with all necessary CRLF.
		 */
		public function do_ics_line_folding( $line ) {
			$len = mb_strlen( $line );
			if ( $len <= 75 ) {
				return $line . "\r\n";
			}

			$chunks = array();
			$start  = 0;
			while ( true ) {
				$chunk     = mb_substr( $line, $start, 75 );
				$chunk_len = mb_strlen( $chunk );
				$start    += $chunk_len;
				if ( $start < $len ) {
					$chunks[] = $chunk . "\r\n ";
				} else {
					$chunks[] = $chunk . "\r\n";
					return implode( '', $chunks );
				}
			}
		}

		/**
		 * Perform the encoding necessary for ICS feed text per RFC 5545, section 3.3.11.
		 *
		 * The backslash must be escaped first, otherwise the backslashes introduced
		 * by the subsequent replacements would themselves be escaped a second time.
		 *
		 * @param string $text The string that needs to be escaped.
		 * @return string The string after escaping for ICS.
		 * @since 0.8
		 */
		public function do_ics_escaping( $text ) {
			$text = str_replace( '\\', '\\\\', $text );
			$text = str_replace( array( "\r\n", "\r", "\n" ), '\n', $text );
			$text = str_replace( ';', '\;', $text );
			$text = str_replace( ',', '\,', $text );
			return $text;
		}

		/**
		 * Convert a time string into a `.ics` formatted time string with the proper GMT offset.
		 *
		 * @param string $time_string       Any time string that `strtotime()` can understand.
		 * @param int    $offset_in_seconds Allows to offset the timestamp generated from $time_string.
		 *
		 * @return string|false
		 */
		public static function ics_format_time( $time_string, $offset_in_seconds = 0 ) {

			// Timestamp it.
			$timestamp = strtotime( $time_string );

			if ( ! $timestamp ) {
				return false;
			}

			// Subtract GMT Offset to return to UTC+0.
			$timestamp -= get_option( 'gmt_offset' ) * HOUR_IN_SECONDS;

			// Add manual offset.
			$timestamp += $offset_in_seconds;

			// \T and \Z are escaped for literal T and Z characters
			return date( 'Ymd\THis\Z', $timestamp );
		}

		/**
		 * Handle a request to regenerate the calendar feed secret
		 *
		 * @since 0.8
		 */
		public function handle_regenerate_calendar_feed_secret() {

			if ( ! isset( $_GET['action'] ) || 'ef_calendar_regenerate_calendar_feed_secret' != $_GET['action'] ) {
				return;
			}

			// Any calendar-capable user may rotate their own feed token (per-user revocation).
			/** This filter is documented in modules/calendar/calendar.php */
			$view_cap = apply_filters( 'ef_view_calendar_cap', 'ef_view_calendar' );
			if ( ! current_user_can( $view_cap ) ) {
				wp_die( esc_html( $this->module->messages['invalid-permissions'] ) );
			}

			if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'ef-regenerate-ics-key' ) ) {
				wp_die( esc_html( $this->module->messages['nonce-failed'] ) );
			}

			// Mint a fresh secret for the current user only; other users' feed URLs are unaffected.
			$this->update_user_meta( get_current_user_id(), self::usermeta_key_prefix . 'ics_secret', wp_generate_password( 32, false ) );

			// The link is on both the calendar and the settings page, so return to the one it was used on.
			$redirect_to = wp_get_referer();
			if ( ! $redirect_to ) {
				$redirect_to = admin_url( 'index.php?page=' . $this->module->slug );
			}
			wp_safe_redirect( add_query_arg( 'message', 'key-regenerated', $redirect_to ) );
			exit;
		}

		/**
		 * Handle a request to regenerate the calendar feed secrets of all users on this site
		 */
		public function handle_regenerate_all_calendar_feed_secrets() {

			if ( ! isset( $_GET['action'] ) || 'ef_calendar_regenerate_all_calendar_feed_secrets' !== $_GET['action'] ) {
				return;
			}

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html( $this->module->messages['invalid-permissions'] ) );
			}

			if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'ef-regenerate-all-ics-keys' ) ) {
				wp_die( esc_html( $this->module->messages['nonce-failed'] ) );
			}

			$user_ids = get_users(
				array(
					'fields'   => 'ID',
					'meta_key' => self::usermeta_key_prefix . 'ics_secret', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only runs on an explicit administrator request.
				)
			);
			foreach ( $user_ids as $user_id ) {
				$this->clear_user_ics_secret( $user_id );
			}

			wp_safe_redirect( add_query_arg( 'message', 'keys-regenerated', admin_url( 'admin.php?page=' . $this->module->settings_slug ) ) );
			exit;
		}

		/**
		 * Get a user's screen options
		 *
		 * @since 0.7
		 * @uses get_user_meta()
		 *
		 * @return array $screen_options The screen options values
		 */
		public function get_screen_options() {

			/**
			 * `num_weeks` has been moved to a filter and out of screen options, it's maintained here for legacy purposes
			 *
			 * @deprecated `num_weeks`
			 */
			$defaults       = array(
				'num_weeks' => (int) $this->total_weeks,
			);
			$current_user   = wp_get_current_user();
			$screen_options = $this->get_user_meta( $current_user->ID, self::usermeta_key_prefix . 'screen_options', true );
			$screen_options = array_merge( (array) $defaults, (array) $screen_options );

			return $screen_options;
		}

		/**
		 * Get the user's filters for calendar, either with $_GET or from saved
		 *
		 * @uses get_user_meta()
		 * @return array $filters All of the set or saved calendar filters
		 */
		public function get_filters() {
			$current_user = wp_get_current_user();
			$filters      = array();
			$old_filters  = $this->get_user_meta( $current_user->ID, self::usermeta_key_prefix . 'filters', true );

			/**
			 * To support legacy screen option for num_weeks
			 */
			$screen_options = $this->get_user_meta( $current_user->ID, self::usermeta_key_prefix . 'screen_options', true );

			$default_filters = array(
				'post_status' => '',
				'cpt'         => '',
				'cat'         => '',
				'author'      => '',
				'num_weeks'   => $this->total_weeks,
				// phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Used for date calculation in calendar context.
				'start_date'  => date( 'Y-m-d', current_time( 'timestamp' ) ),
			);
			$old_filters     = array_merge( $default_filters, isset( $screen_options['num_weeks'] ) ? array( 'num_weeks' => $screen_options['num_weeks'] ) : array(), (array) $old_filters );

			// Sanitize and validate any newly added filters.
			foreach ( $old_filters as $key => $old_value ) {
				if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filter values are sanitized below and stored per user.
					$new_value = $this->sanitize_filter( $key, $_GET[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Filter values are sanitized by sanitize_filter().
					if ( false !== $new_value ) {
						$filters[ $key ] = $new_value;
						continue;
					}
				}
				$filters[ $key ] = $old_value;
			}

			// Set the start date as the beginning of the week, according to blog settings.
			$filters['start_date'] = $this->get_beginning_of_week( $filters['start_date'] );

			/**
			 * Filters the current user's calendar filter selections.
			 *
			 * Runs each time the calendar reads the selections, after values from the URL have
			 * been sanitized and merged with the user's saved values. The result is saved to the
			 * user's meta, used to build the calendar query and start date, and passed to the
			 * calendar's React filter controls. Return an array with the same keys.
			 *
			 * @since 0.8
			 *
			 * @param array $filters     Filter values, with keys 'post_status', 'cpt', 'cat', 'author',
			 *                           'num_weeks' and 'start_date'. 'start_date' is a Y-m-d date
			 *                           already moved back to the start of its week.
			 * @param array $old_filters The user's previously saved filter values, merged over the
			 *                           defaults, with the same keys.
			 */
			$filters = apply_filters( 'ef_calendar_filter_values', $filters, $old_filters );

			$this->update_user_meta( $current_user->ID, self::usermeta_key_prefix . 'filters', $filters );

			return $filters;
		}

		/**
		 * Build all of the HTML for the calendar view.
		 */
		public function view_calendar() {
			$supported_post_types = $this->get_post_types_for_module( $this->module );

			// Get filters either from $_GET or from user settings.
			$filters = $this->get_filters();

			// Total number of weeks to display on the calendar. Run it through a filter in case we want to override the
			// user's standard.
			/** This filter is documented in modules/calendar/calendar.php */
			$this->total_weeks = apply_filters( 'ef_calendar_total_weeks', $filters['num_weeks'], 'dashboard' );

			$dotw = array(
				'Sat',
				'Sun',
			);
			/**
			 * Filters which days of the week get the `weekend-day` class on the calendar screen.
			 *
			 * @since 0.7
			 *
			 * @param string[] $dotw Three-letter English day abbreviations, as produced by
			 *                       `date( 'D' )`. Default array( 'Sat', 'Sun' ).
			 */
			$dotw = apply_filters( 'ef_calendar_weekend_days', $dotw );

			// For generating the WP Query objects later on.
			$post_query_args  = array(
				'post_status' => $filters['post_status'],
				'post_type'   => $filters['cpt'],
				'cat'         => $filters['cat'],
				'author'      => $filters['author'],
			);
			$this->start_date = $filters['start_date'];

			// We use this later to label posts if they need labeling.
			if ( count( $supported_post_types ) > 1 ) {
				$all_post_types = get_post_types( null, 'objects' );
			}
			$dates        = array();
			$heading_date = $filters['start_date'];
			for ( $i = 0; $i < 7; $i++ ) {
				$dates[ $i ]  = $heading_date;
				$heading_date = date( 'Y-m-d', strtotime( '+1 day', strtotime( $heading_date ) ) );
			}

			// We sort by post statuses, eventually.
			$post_statuses = $this->get_calendar_post_stati();
			?>
		<div class="wrap">
			<div id="ef-calendar-title"><!-- Calendar Title -->
				<?php echo '<img src="' . esc_url( $this->module->img_url ) . '" class="module-icon icon32" />'; ?>
				<h2><?php esc_html_e( 'Calendar', 'edit-flow' ); ?>&nbsp;<span class="time-range"><?php $this->calendar_time_range(); ?></span></h2>
			</div><!-- /Calendar Title -->

			<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Rendering only; the regenerate request verifies its own nonce.
			if ( isset( $_GET['message'] ) && 'key-regenerated' === $_GET['message'] ) {
				wp_admin_notice( esc_html( $this->module->messages['key-regenerated'] ), array( 'type' => 'success' ) );
			}

				// Handle posts that have been trashed or untrashed.
				// phpcs:disable WordPress.Security.NonceVerification.Recommended -- These GET params are set by WordPress core's trash/untrash actions.
			if ( isset( $_GET['trashed'] ) || isset( $_GET['untrashed'] ) ) {
				echo '<div id="trashed-message" class="updated"><p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				if ( isset( $_GET['trashed'] ) && (int) $_GET['trashed'] ) {
					$trashed_count = (int) $_GET['trashed'];
					/* translators: %d: number of posts trashed */
					echo esc_html( sprintf( _n( '%d post moved to the trash.', '%d posts moved to the trash.', $trashed_count, 'edit-flow' ), $trashed_count ) );

					// Only build an Undo link from strictly-numeric ids; a
					// user-crafted value must not be able to inject extra
					// query arguments into the resulting URL.
					$ids_raw  = isset( $_GET['ids'] ) ? sanitize_text_field( wp_unslash( $_GET['ids'] ) ) : '';
					$pid_list = array_values( array_filter( array_map( 'absint', explode( ',', $ids_raw ) ) ) );
					if ( ! empty( $pid_list ) ) {
						$post_type = get_post_type( $pid_list[0] );
						if ( $post_type && post_type_exists( $post_type ) ) {
							$undo_url = add_query_arg(
								array(
									'post_type' => $post_type,
									'doaction'  => 'undo',
									'action'    => 'untrash',
									'ids'       => implode( ',', $pid_list ),
								),
								admin_url( 'edit.php' )
							);
							echo ' <a href="' . esc_url( wp_nonce_url( $undo_url, 'bulk-posts' ) ) . '">' . esc_html__( 'Undo', 'edit-flow' ) . '</a><br />';
						}
					}
					unset( $_GET['trashed'] );
				}
				if ( isset( $_GET['untrashed'] ) && (int) $_GET['untrashed'] ) {
					$untrashed_count = (int) $_GET['untrashed'];
					/* translators: %d: number of posts restored */
					echo esc_html( sprintf( _n( '%d post restored from the Trash.', '%d posts restored from the Trash.', $untrashed_count, 'edit-flow' ), $untrashed_count ) );
					unset( $_GET['untrashed'] );
				}
				echo '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				// phpcs:enable WordPress.Security.NonceVerification.Recommended
			}
			?>

			<div id="ef-calendar-navigation-mount"></div> <!-- Mount point for React -->

			<div id="ef-calendar-wrap"><!-- Calendar Wrapper -->

			<?php
				$table_classes = array();
				// CSS doesn't like our classes to start with numbers.
			if ( 1 == $this->total_weeks ) {
				$table_classes[] = 'one-week-showing';
			} elseif ( 2 == $this->total_weeks ) {
				$table_classes[] = 'two-weeks-showing';
			} elseif ( 3 == $this->total_weeks ) {
				$table_classes[] = 'three-weeks-showing';
			}

				/**
				 * Filters the CSS classes on the calendar's table.
				 *
				 * @since 0.7
				 *
				 * @param string[] $table_classes Class names. Default 'one-week-showing', 'two-weeks-showing'
				 *                                or 'three-weeks-showing' when that many weeks are shown,
				 *                                otherwise empty.
				 */
				$table_classes = apply_filters( 'ef_calendar_table_classes', $table_classes );
			?>
			<table id="ef-calendar-view" class="<?php echo esc_attr( implode( ' ', $table_classes ) ); ?>">
				<thead>
				<tr class="calendar-heading">
					<?php echo $this->get_time_period_header( $dates ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</tr>
				</thead>
				<tbody>

				<?php
				$current_month = date_i18n( 'F', strtotime( $filters['start_date'] ) );
				for ( $current_week = 1; $current_week <= $this->total_weeks; $current_week++ ) :
					// We need to set the object variable for our posts_where filter.
					$this->current_week = $current_week;
					$week_posts         = $this->get_calendar_posts_for_week( $post_query_args );
					$date_format        = 'Y-m-d';
					$week_single_date   = $this->get_beginning_of_week( $filters['start_date'], $date_format, $current_week );
					$week_dates         = array();
					$split_month        = false;
					for ( $i = 0; $i < 7; $i++ ) {
						$week_dates[ $i ]  = $week_single_date;
						$single_date_month = date_i18n( 'F', strtotime( $week_single_date ) );
						if ( $single_date_month != $current_month ) {
							$split_month   = $single_date_month;
							$current_month = $single_date_month;
						}
						$week_single_date = date( 'Y-m-d', strtotime( '+1 day', strtotime( $week_single_date ) ) );
					}
					?>
					<?php if ( $split_month ) : ?>
				<tr class="month-marker">
						<?php
						foreach ( $week_dates as $key => $week_single_date ) {
							if ( date_i18n( 'F', strtotime( $week_single_date ) ) != $split_month && date_i18n( 'F', strtotime( '+1 day', strtotime( $week_single_date ) ) ) == $split_month ) {
								$previous_month = date_i18n( 'F', strtotime( $week_single_date ) );
								echo '<td class="month-marker-previous">' . esc_html( $previous_month ) . '</td>';
							} elseif ( date_i18n( 'F', strtotime( $week_single_date ) ) == $split_month && date_i18n( 'F', strtotime( '-1 day', strtotime( $week_single_date ) ) ) != $split_month ) {
								echo '<td class="month-marker-current">' . esc_html( $split_month ) . '</td>';
							} else {
								echo '<td class="month-marker-empty"></td>';
							}
						}
						?>
				</tr>
				<?php endif; ?>

				<tr class="week-unit">
					<?php foreach ( $week_dates as $day_num => $week_single_date ) : ?>
						<?php
						// Sort all of the day's posts by post status order.
						if ( ! empty( $week_posts[ $week_single_date ] ) ) {
							$week_posts_by_status = array();
							foreach ( $post_statuses as $post_status ) {
								$week_posts_by_status[ $post_status->name ] = array();
							}
							// These statuses aren't handled by custom statuses or post statuses.
							$week_posts_by_status['private'] = array();
							$week_posts_by_status['publish'] = array();
							$week_posts_by_status['future']  = array();
							foreach ( $week_posts[ $week_single_date ] as $num => $post ) {
								$week_posts_by_status[ $post->post_status ][ $num ] = $post;
							}
							unset( $week_posts[ $week_single_date ] );
							foreach ( $week_posts_by_status as $status ) {
								foreach ( $status as $num => $post ) {
									$week_posts[ $week_single_date ][] = $post;
								}
							}
						}

						$td_classes = array(
							'day-unit',
						);
						$day_name   = date( 'D', strtotime( $week_single_date ) );

						if ( in_array( $day_name, $dotw ) ) {
							$td_classes[] = 'weekend-day';
						}

						// phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Used for date comparison in calendar display.
						if ( date( 'Y-m-d', current_time( 'timestamp' ) ) == $week_single_date ) {
							$td_classes[] = 'today';
						}

						// Last day of the week.
						if ( 6 == $day_num ) {
							$td_classes[] = 'last-day';
						}

						/**
						 * Filters the CSS classes on each day's table cell.
						 *
						 * Keep 'day-unit': the calendar's scripts rely on it for dragging, inline edits
						 * and "Show more".
						 *
						 * @since 0.7
						 *
						 * @param string[] $td_classes       Class names. Always includes 'day-unit'; also
						 *                                   'weekend-day', 'today' and 'last-day' where they apply.
						 * @param string   $week_single_date The day, as Y-m-d.
						 */
						$td_classes = apply_filters( 'ef_calendar_table_td_classes', $td_classes, $week_single_date );
						// phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Used for date comparison in calendar display.
						$is_today = date( 'Y-m-d', current_time( 'timestamp' ) ) == $week_single_date;
						?>
				<td class="<?php echo esc_attr( implode( ' ', $td_classes ) ); ?>" id="date-<?php echo esc_attr( $week_single_date ); ?>">
					<button class='schedule-new-post-button'>+</button>
						<?php if ( $is_today ) : ?>
						<div class="day-unit-today"><?php esc_html_e( 'Today', 'edit-flow' ); ?></div>
					<?php endif; ?>
					<div class="day-unit-label"><?php echo esc_html( date( 'j', strtotime( $week_single_date ) ) ); ?></div>
					<ul class="post-list">
						<?php
						$this->hidden = 0;
						if ( ! empty( $week_posts[ $week_single_date ] ) ) {
							/**
							 * Filters the posts shown on a single day of the calendar screen.
							 *
							 * Despite its name, it runs once per day, and only for days that have at least one
							 * post, after the posts have been sorted by status. It doesn't affect the iCal feed.
							 *
							 * @since 0.7.1
							 *
							 * @param WP_Post[] $posts            The day's posts, in display order.
							 * @param string    $week_single_date The day, as Y-m-d.
							 */
							$week_posts[ $week_single_date ] = apply_filters( 'ef_calendar_posts_for_week', $week_posts[ $week_single_date ], $week_single_date );

							foreach ( $week_posts[ $week_single_date ] as $num => $post ) {
								/**
								 * Filters the HTML for a single post on the calendar screen before the default is built.
								 *
								 * Return a non-empty string to replace the default list item for this post, or an
								 * empty value to keep the default. The string is printed without escaping. A
								 * replaced item doesn't count towards the "Show more" link.
								 *
								 * @since 0.8.3
								 *
								 * @param string      $html             HTML for the post item. Default empty.
								 * @param EF_Calendar $calendar         The calendar module instance.
								 * @param int         $num              The post's position in the day's list, starting at 0.
								 * @param WP_Post     $post             The post.
								 * @param string      $week_single_date The day, as Y-m-d.
								 */
								$output = apply_filters( 'ef_pre_calendar_single_date_item_html', '', $this, $num, $post, $week_single_date );
								if ( ! $output ) {
									$output = $this->generate_post_li_html( $post, $week_single_date, $num );
								}
								echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							}
						}
						?>
					</ul>
						<?php if ( $this->hidden ) : ?>
						<a class="show-more" href="#"><?php /* translators: %s: number of posts to show */ printf( esc_html( _n( 'Show %s more', 'Show %s more', absint( $this->hidden ), 'edit-flow' ) ), esc_html( number_format_i18n( absint( $this->hidden ) ) ) ); ?></a>
					<?php endif; ?>

						<?php
						if ( current_user_can( $this->create_post_cap ) ) :
							$date_formatted = date_i18n( get_option( 'date_format' ), strtotime( $week_single_date ) );
							?>

						<form method="POST" class="post-insert-dialog">
							<?php /* translators: 1: the post type's "Add New Post" label, 2: date */ ?>
							<h1><?php printf( esc_html__( '%1$s on %2$s', 'edit-flow' ), esc_html( $this->get_quick_create_post_type_label( 'add_new_item' ) ), esc_html( $date_formatted ) ); ?></h1>
							<input type="text" class="post-insert-dialog-post-title" name="post-insert-dialog-post-title" placeholder="<?php esc_attr_e( 'Title', 'edit-flow' ); ?>">
							<input type="hidden" class="post-insert-dialog-post-date" name="post-insert-dialog-post-title" value="<?php echo esc_attr( $week_single_date ); ?>">
							<div class="post-insert-dialog-controls">
								<input type="submit" class="button left" value="<?php echo esc_attr_x( 'Create', 'button', 'edit-flow' ); ?>">
								<a class="post-insert-dialog-edit-post-link" href="#"><?php echo esc_html( $this->get_quick_create_post_type_label( 'edit_item' ) ); ?>&nbsp;&raquo;</a>
							</div>
							<div class="spinner">&nbsp;</div>
						</form>
						<?php endif; ?>

					</td>
					<?php endforeach; ?>
					</tr>

					<?php endfor; ?>

					</tbody>
					</table><!-- /Week Wrapper -->
					<?php
					// Nonce field for AJAX actions.
					wp_nonce_field( 'ef-calendar-modify', 'ef-calendar-modify' );
					?>

					<div class="clear"></div>
				</div><!-- /Calendar Wrapper -->

				</div>

			<?php
		}

		/**
		 * Generates the HTML for a single post item in the calendar.
		 *
		 * @param object $post      The WordPress post in question.
		 * @param string $post_date The date of the post.
		 * @param int    $num       The index of the post.
		 *
		 * @return string HTML for a single post item.
		 */
		public function generate_post_li_html( $post, $post_date, $num = 0 ) {

			ob_start();
			$post_id       = $post->ID;
			$status_object = get_post_status_object( get_post_status( $post_id ) );

			$post_classes = array(
				'day-item',
				'custom-status-' . $post->post_status,
			);
			// Only allow the user to drag the post if they have permissions to
			// or if it's in an approved post status
			// This is checked on the ajax request too.
			if ( $this->current_user_can_modify_post( $post ) && ! in_array( $post->post_status, $this->published_statuses ) ) {
				$post_classes[] = 'sortable';
			}

			if ( in_array( $post->post_status, $this->published_statuses ) ) {
				$post_classes[] = 'is-published';
			}

			// Hide posts over a certain number to prevent clutter, unless user is only viewing 1 or 2 weeks.
			/**
			 * Filters how many posts a day shows before the rest are hidden behind a "Show more" link.
			 *
			 * Posts are only hidden when the calendar shows more than two weeks. Positions count
			 * from zero, so with the default of 4 the fifth and later posts get the 'hidden' class.
			 *
			 * @since 0.8
			 *
			 * @param int $max_visible_posts_per_date Number of visible posts. Default 4.
			 */
			$max_visible_posts = apply_filters( 'ef_calendar_max_visible_posts_per_date', $this->max_visible_posts_per_date );

			if ( $num >= $max_visible_posts && $this->total_weeks > 2 ) {
				$post_classes[] = 'hidden';
				++$this->hidden;
			}
			/**
			 * Filters the CSS classes on a post's list item in the calendar.
			 *
			 * Runs for every post item, including the one returned after quick-creating a post.
			 * Removing 'sortable' stops the post from being dragged. Adding it doesn't let a user
			 * move a post they can't edit: the server still checks permissions on every move.
			 *
			 * @since 0.7
			 *
			 * @param string[] $post_classes Class names. Always includes 'day-item' and
			 *                               'custom-status-{status}'; also 'sortable', 'is-published'
			 *                               and 'hidden' where they apply.
			 * @param string   $post_date    The day, as Y-m-d.
			 * @param int      $post_id      The post ID.
			 */
			$post_classes = apply_filters( 'ef_calendar_table_td_li_classes', $post_classes, $post_date, $post->ID );

			// Quick create uses this to open a new post in the editor.
			$edit_link = $this->current_user_can_modify_post( $post ) ? get_edit_post_link( $post->ID, 'raw' ) : '';

			?>
		<li class="<?php echo esc_attr( implode( ' ', $post_classes ) ); ?>" id="post-<?php echo esc_attr( $post->ID ); ?>" tabindex="0"<?php echo $edit_link ? ' data-edit-link="' . esc_url( $edit_link ) . '"' : ''; ?>>
			<div style="clear:right;"></div>
			<div class="item-static">
				<div class="item-default-visible">
					<div class="item-status"><span class="status-text"><?php echo esc_html( $status_object->label ); ?></span></div>
					<div class="inner">
						<span class="item-headline post-title"><strong><?php echo esc_html( _draft_or_post_title( $post->ID ) ); ?></strong></span>
					</div>
					<?php
					/**
					 * Fires inside each post's always-visible area on the calendar screen.
					 *
					 * Runs after the status and title. Print any extra markup to show on the item.
					 *
					 * @since 0.9
					 *
					 * @param int $post_id The post ID.
					 */
					do_action( 'ef_calendar_item_html', $post->ID );
					?>
				</div>
			</div>
		</li>
			<?php

			$post_li_html = ob_get_contents();
			ob_end_clean();

			return $post_li_html;
		}

		/**
		 * Generate the inner HTML elements for a calendar item.
		 *
		 * Functionality for generating the inner html elements on the calendar
		 * has been separated out so various ajax functions can reload certain
		 * parts of an inner html element.
		 *
		 * @since 0.8
		 *
		 * @param array   $ef_calendar_item_information_fields Array of information fields.
		 * @param WP_Post $post                                The post object.
		 */
		public function get_inner_information( $ef_calendar_item_information_fields, $post ) {
			?>
			<table class="item-information">
				<?php foreach ( $this->get_post_information_fields( $post ) as $field => $values ) : ?>
					<tr class="item-field item-information-<?php echo esc_attr( $field ); ?>">
						<th class="label"><?php echo esc_html( $values['label'] ); ?>:</th>
						<?php if ( $values['value'] && isset( $values['type'] ) ) : ?>
							<?php if ( isset( $values['editable'] ) && $this->current_user_can_modify_post( $post ) ) : ?>
								<?php $editable_class = $values['editable'] ? 'editable-value' : ''; ?>
								<td class="value <?php echo esc_attr( $editable_class ); ?>"><?php echo esc_html( $values['value'] ); ?></td>
								<?php if ( $values['editable'] ) : ?>
									<?php $metadata_term = preg_replace( '/^(?:tax_|editorial-metadata-)/', '', $field ); // Only the prefix, so names that contain "tax_" stay whole. ?>
									<td class="editable-html hidden" data-type="<?php echo esc_attr( $values['type'] ); ?>" data-metadataterm="<?php echo esc_attr( $metadata_term ); ?>"><?php echo $this->get_editable_html( $values['type'], $values['value'], $post, $metadata_term ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_editable_html() escapes each branch (esc_attr/esc_html) and otherwise returns only static markup or core-escaped wp_dropdown_users()/wp_terms_checklist() output. ?></td>
								<?php endif; ?>
							<?php else : ?>
								<td class="value"><?php echo esc_html( $values['value'] ); ?></td>
							<?php endif; ?>
						<?php elseif ( $values['value'] ) : ?>
							<td class="value"><?php echo esc_html( $values['value'] ); ?></td>
						<?php else : ?>
						<td class="value"><em class="none"><?php esc_html_e( 'None', 'edit-flow' ); ?></em></td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
				<?php
				/**
				 * Fires at the end of the details table in each post's pop-up on the calendar screen.
				 *
				 * Runs after the information fields. The output goes inside a `<table>`, so print
				 * `<tr>` rows.
				 *
				 * @since 0.7
				 *
				 * @param int $post_id The post ID.
				 */
				do_action( 'ef_calendar_item_additional_html', $post->ID );
				?>
			</table>
			<?php
				$post_type_object = get_post_type_object( $post->post_type );
				$item_actions     = array();
			if ( $this->current_user_can_modify_post( $post ) ) {
				// Edit this post.
				$item_actions['edit'] = '<a href="' . esc_url( get_edit_post_link( $post->ID, true ) ) . '" title="' . esc_attr__( 'Edit this item', 'edit-flow' ) . '">' . esc_html__( 'Edit', 'edit-flow' ) . '</a>';
				// Trash this post.
				$item_actions['trash'] = '<a href="' . esc_url( get_delete_post_link( $post->ID ) ) . '" title="' . esc_attr__( 'Trash this item', 'edit-flow' ) . '">' . esc_html_x( 'Trash', 'verb', 'edit-flow' ) . '</a>';
				// Preview/view this post.
				if ( ! in_array( $post->post_status, $this->published_statuses ) ) {
					/* translators: %s: post title */
					$item_actions['view'] = '<a href="' . esc_url( apply_filters( 'preview_post_link', add_query_arg( 'preview', 'true', get_permalink( $post->ID ) ), $post ) ) . '" title="' . esc_attr( sprintf( __( 'Preview &#8220;%s&#8221;', 'edit-flow' ), $post->post_title ) ) . '" rel="permalink">' . esc_html__( 'Preview', 'edit-flow' ) . '</a>';
				} elseif ( 'trash' != $post->post_status ) {
					/* translators: %s: post title */
					$item_actions['view'] = '<a href="' . esc_url( get_permalink( $post->ID ) ) . '" title="' . esc_attr( sprintf( __( 'View &#8220;%s&#8221;', 'edit-flow' ), $post->post_title ) ) . '" rel="permalink">' . esc_html__( 'View', 'edit-flow' ) . '</a>';
				}
				// Save metadata.
				/* translators: %s: post title */
				$item_actions['save hidden'] = '<a href="#savemetadata" id="save-editorial-metadata" class="post-' . esc_attr( $post->ID ) . '" title="' . esc_attr( sprintf( __( 'Save &#8220;%s&#8221;', 'edit-flow' ), $post->post_title ) ) . '" >' . esc_html__( 'Save', 'edit-flow' ) . '</a>';
			}
				/**
				 * Filters the action links at the bottom of each post's pop-up on the calendar screen.
				 *
				 * Each link is printed without escaping inside a `<span>` with its key as the class.
				 * 'save hidden' is printed separately and shown only while a field is being edited;
				 * removing it stops inline edits from being saved.
				 *
				 * @since 0.7
				 *
				 * @param array $item_actions Link HTML keyed by CSS class. If the user can modify the
				 *                            post: 'edit', 'trash', 'view' and 'save hidden'. Otherwise
				 *                            empty.
				 * @param int   $post_id      The post ID.
				 */
				$item_actions = apply_filters( 'ef_calendar_item_actions', $item_actions, $post->ID );
			if ( count( $item_actions ) ) {
				// Separate the save action to render it on its own row.
				$save_action = '';
				if ( isset( $item_actions['save hidden'] ) ) {
					$save_action = $item_actions['save hidden'];
					unset( $item_actions['save hidden'] );
				}

				echo '<div class="item-actions">';
				$html = '';
				foreach ( $item_actions as $class => $item_action ) {
					$html .= '<span class="' . esc_attr( $class ) . '">' . $item_action . '</span> | '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo rtrim( $html, ' | ' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

				// Render save button on its own row (hidden by default, shown via JS when editing).
				if ( $save_action ) {
					echo '<span class="save hidden">' . $save_action . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '</div>';
			}
			?>
			<div style="clear:right;"></div>
			<?php
		}

		/**
		 * Get editable HTML for a metadata field type.
		 *
		 * @param string       $type     The metadata field type.
		 * @param string       $value    The current field value.
		 * @param WP_Post|null $post     The post being edited. Needed for hierarchical taxonomies.
		 * @param string       $taxonomy The taxonomy name. Needed for hierarchical taxonomies.
		 * @return string|void The HTML input element.
		 */
		public function get_editable_html( $type, $value, $post = null, $taxonomy = '' ) {

			switch ( $type ) {
				case 'text':
				case 'location':
				case 'number':
					return '<input type="text" class="metadata-edit-' . esc_attr( $type ) . '" value="' . esc_attr( $value ) . '"/>';
				case 'paragraph':
					return '<textarea type="text" class="metadata-edit-' . esc_attr( $type ) . '">' . esc_html( $value ) . '</textarea>';
				case 'date':
					// Convert display value to datetime-local format (Y-m-d\TH:i).
					$datetime_value = '';
					if ( ! empty( $value ) ) {
						$timestamp = strtotime( $value );
						if ( false !== $timestamp ) {
							$datetime_value = date( 'Y-m-d\TH:i', $timestamp );
						}
					}
					return '<input type="datetime-local" value="' . esc_attr( $datetime_value ) . '" class="metadata-edit-' . esc_attr( $type ) . '"/>';
				case 'checkbox':
					$output = '<select class="metadata-edit">';

					// $value is the translated display value from EF_Editorial_Metadata::get_editorial_metadata_value_output().
					if ( __( 'No', 'edit-flow' ) === $value ) {
						$output .= '<option value="0">' . esc_html__( 'No', 'edit-flow' ) . '</option><option value="1">' . esc_html__( 'Yes', 'edit-flow' ) . '</option>';
					} else {
						$output .= '<option value="1">' . esc_html__( 'Yes', 'edit-flow' ) . '</option><option value="0">' . esc_html__( 'No', 'edit-flow' ) . '</option>';
					}

					$output .= '</select>';

					return $output;
				case 'user':
					// The dropdown is the same for every post, so build it once per request rather than querying all users per post.
					if ( null === $this->user_dropdown_html ) {
						$this->user_dropdown_html = wp_dropdown_users( array( 'echo' => false ) );
					}
					return $this->user_dropdown_html;
				case 'taxonomy':
					return '<input type="text" class="metadata-edit-' . esc_attr( $type ) . '" value="' . esc_attr( $value ) . '" />';
				case 'taxonomy hierarchical':
					if ( ! $post || ! $taxonomy ) {
						return '';
					}
					if ( ! function_exists( 'wp_terms_checklist' ) ) {
						require_once ABSPATH . 'wp-admin/includes/template.php';
					}
					// A checkbox tree, so posts keep all of their terms instead of being reduced to one.
					$checklist = wp_terms_checklist(
						$post->ID,
						array(
							'taxonomy'      => $taxonomy,
							'checked_ontop' => false,
							'echo'          => false,
						)
					);
					return '<ul class="categorychecklist">' . $checklist . '</ul>';
			}
		}

		/**
		 * Get the information fields to be presented with each post popup.
		 *
		 * @since 0.8
		 *
		 * @param object $post Post to gather information fields for.
		 * @return array $information_fields All of the information fields to be presented.
		 */
		public function get_post_information_fields( $post ) {

			$information_fields = array();
			// Post author.
			$information_fields['author'] = array(
				'label' => __( 'Author', 'edit-flow' ),
				'value' => get_the_author_meta( 'display_name', $post->post_author ),
				'type'  => 'author',
			);

			// If the calendar supports more than one post type, show the post type label.
			if ( count( $this->get_post_types_for_module( $this->module ) ) > 1 ) {
				$information_fields['post_type'] = array(
					'label' => __( 'Post Type', 'edit-flow' ),
					'value' => get_post_type_object( $post->post_type )->labels->singular_name,
				);
			}
			// Publication time for published statuses.
			$published_statuses = array(
				'publish',
				'future',
				'private',
			);
			if ( in_array( $post->post_status, $published_statuses ) ) {
				if ( 'future' == $post->post_status ) {
					$information_fields['post_date'] = array(
						'label' => _x( 'Scheduled', 'post status', 'edit-flow' ),
						'value' => get_the_time( null, $post->ID ),
					);
				} else {
					$information_fields['post_date'] = array(
						'label' => _x( 'Published', 'post status', 'edit-flow' ),
						'value' => get_the_time( null, $post->ID ),
					);
				}
			}
			// Taxonomies and their values.
			$args       = array(
				'post_type' => $post->post_type,
			);
			$taxonomies = get_object_taxonomies( $args, 'object' );
			foreach ( (array) $taxonomies as $taxonomy ) {
				// Sometimes taxonomies skip by, so let's make sure it has a label too.
				if ( ! $taxonomy->public || ! $taxonomy->label ) {
					continue;
				}

				$terms = get_the_terms( $post->ID, $taxonomy->name );
				if ( ! $terms || is_wp_error( $terms ) ) {
					continue;
				}

				$key = 'tax_' . $taxonomy->name;
				if ( count( $terms ) ) {
					$value = '';
					foreach ( (array) $terms as $term ) {
						$value .= $term->name . ', ';
					}
					$value = rtrim( $value, ', ' );
				} else {
					$value = '';
				}
				$information_fields[ $key ] = array(
					'label' => $taxonomy->label,
					'value' => $value,
				);

				// Hierarchical taxonomies (like categories) are edited with a checkbox tree in the
				// quick edit modal, which is only loaded on demand, so it costs nothing on page load.
				$information_fields[ $key ]['type'] = is_taxonomy_hierarchical( $taxonomy->name ) ? 'taxonomy hierarchical' : 'taxonomy';

				if ( 'page' == $post->post_type ) {
					$ed_cap = 'edit_page';
				} else {
					$ed_cap = 'edit_post';
				}

				if ( current_user_can( $ed_cap, $post->ID ) && current_user_can( $taxonomy->cap->assign_terms ) ) {
					$information_fields[ $key ]['editable'] = true;
				}
			}

			/**
			 * Filters the details shown for a post on the calendar screen and in the iCal feed.
			 *
			 * Sets the rows in the calendar pop-up and the DESCRIPTION of each event in the iCal
			 * feed. 'label' and 'value' must be strings; they are escaped as plain text. Only set
			 * 'editable' on a field whose 'type' the calendar can save.
			 *
			 * @since 0.7
			 *
			 * @param array $information_fields Fields keyed by name. Each is an array with 'label' and
			 *                                  'value', and optionally 'type' and 'editable'. Default
			 *                                  keys include 'author', 'post_type', 'post_date' and
			 *                                  'tax_{taxonomy}', where they apply.
			 * @param int   $post_id            The post ID.
			 */
			$information_fields = apply_filters( 'ef_calendar_item_information_fields', $information_fields, $post->ID );
			foreach ( $information_fields as $field => $values ) {
				// Allow filters to hide empty fields or to hide any given individual field. Hide empty fields by default.
				/**
				 * Filters whether fields with an empty value are left out of a post's details.
				 *
				 * Runs once for each field of each post. A value is empty if `empty()` says so, which
				 * includes '0'. Return false to keep empty fields, shown as "None" on the calendar
				 * screen.
				 *
				 * @since 0.7
				 *
				 * @param bool $hide    Whether to hide empty fields. Default true.
				 * @param int  $post_id The post ID.
				 */
				if ( ( apply_filters( 'ef_calendar_hide_empty_item_information_fields', true, $post->ID ) && empty( $values['value'] ) )
					/**
					 * Filters whether to hide a named field from a post's details.
					 *
					 * The dynamic portion of the hook name, `$field`, refers to the field's key, such as
					 * 'author', 'post_type', 'post_date', 'tax_{taxonomy}' or 'editorial-metadata-{term slug}'.
					 * Applies on the calendar screen and in the iCal feed. Not called for a field already
					 * hidden for being empty.
					 *
					 * @since 0.7
					 *
					 * @param bool $hide    Whether to hide the field. Default false.
					 * @param int  $post_id The post ID.
					 */
					|| apply_filters( "ef_calendar_hide_{$field}_item_information_field", false, $post->ID ) ) {
					unset( $information_fields[ $field ] );
				}
			}
			return $information_fields;
		}

		/**
		 * Generate the calendar header for a given range of dates.
		 *
		 * @param array $dates Date range for the header.
		 * @return string $html Generated HTML for the header.
		 */
		public function get_time_period_header( $dates ) {

			$html = '';
			foreach ( $dates as $date ) {
				$html .= '<th class="column-heading" >';
				$html .= esc_html( date_i18n( 'l', strtotime( $date ) ) );
				$html .= '</th>';
			}

			return $html;
		}

		/**
		 * Query to get all of the calendar posts for a given day.
		 *
		 * @param array  $args    Any filter arguments we want to pass.
		 * @param string $context Where the query is coming from, to distinguish dashboard and subscriptions.
		 * @return array $posts All of the posts as an array sorted by date.
		 */
		public function get_calendar_posts_for_week( $args = array(), $context = 'dashboard' ) {

			$supported_post_types = $this->get_post_types_for_module( $this->module );
			$defaults             = array(
				'post_status'    => null,
				'cat'            => null,
				'author'         => null,
				'post_type'      => $supported_post_types,
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Calendar needs to show all posts for the week.
				'posts_per_page' => 200,
				'no_found_rows'  => true,
			);

			$args = array_merge( $defaults, $args );

			// Unpublished as a status is just an array of everything but 'publish'.
			if ( 'unpublish' == $args['post_status'] ) {
				$args['post_status'] = '';
				$post_stati          = wp_filter_object_list( $this->get_calendar_post_stati(), array( 'name' => 'publish' ), 'not' );

				/**
				 * Filters whether the "Unpublished" status filter includes scheduled posts.
				 *
				 * Only runs when a user picks "Unpublished" on the calendar screen. The Story Budget
				 * module applies the same filter.
				 *
				 * @since 0.6.3
				 *
				 * @param bool $show Whether to include scheduled ('future') posts. Default false.
				 */
				if ( ! apply_filters( 'ef_show_scheduled_as_unpublished', false ) ) {
					$post_stati = wp_filter_object_list( $post_stati, array( 'name' => 'future' ), 'not' );
				}

				$args['post_status'] .= implode( ',', wp_list_pluck( $post_stati, 'name' ) );
			}
			// The WP functions for printing the category and author assign a value of 0 to the default
			// options, but passing this to the query is bad (trashed and auto-draft posts appear!), so
			// unset those arguments.
			if ( '0' === $args['cat'] ) {
				unset( $args['cat'] );
			}
			if ( '0' === $args['author'] ) {
				unset( $args['author'] );
			}

			if ( empty( $args['post_type'] ) || ! in_array( $args['post_type'], $supported_post_types ) ) {
				$args['post_type'] = $supported_post_types;
			}

			$beginning_date = $this->get_beginning_of_week( $this->start_date, 'Y-m-d', $this->current_week );
			$ending_date    = $this->get_ending_of_week( $beginning_date );

			$args['date_query'] = array(
				'after'     => $beginning_date,
				'before'    => $ending_date,
				'inclusive' => true,
			);

			/**
			 * Filters the WP_Query arguments used to fetch one week of calendar posts.
			 *
			 * Runs once per week shown, on the calendar screen and in the iCal feed. In the iCal
			 * feed, if the feed's user can't edit others' posts, 'author' is set to that user
			 * after this filter runs, so it can't widen the feed to other authors' posts.
			 *
			 * @since 0.6.5
			 *
			 * @param array  $args    WP_Query arguments: 'post_status', 'cat', 'author', 'post_type',
			 *                        'posts_per_page' (default 200) and a 'date_query' covering one week.
			 * @param string $context Where the posts are shown: 'dashboard' for the calendar screen,
			 *                        'ics_subscription' for the iCal feed.
			 */
			$args = apply_filters( 'ef_calendar_posts_query_args', $args, $context );

			// In the public .ics subscription context the request runs as the resolved feed user
			// (see handle_ics_subscription()). Mirror the core posts list: a user who cannot edit
			// others' posts only sees their own, so a leaked feed URL cannot disclose other
			// authors' unpublished posts. Applied after the filter so it cannot be bypassed via
			// ef_calendar_posts_query_args. The dashboard calendar (cap-gated) is unaffected.
			if ( 'ics_subscription' === $context && ! current_user_can( 'edit_others_posts' ) ) {
				$args['author'] = get_current_user_id();
			}

			$post_results = new WP_Query( $args );

			$posts = array();
			while ( $post_results->have_posts() ) {
				$post_results->the_post();
				global $post;
				$key_date             = date( 'Y-m-d', strtotime( $post->post_date ) );
				$posts[ $key_date ][] = $post;
			}

			return $posts;
		}

		/**
		 * Gets the link for the next time period.
		 *
		 * @param string $direction    'previous' or 'next', direction to go in time.
		 * @param array  $filters      Any filters that need to be applied.
		 * @param int    $weeks_offset Number of weeks we're offsetting the range.
		 * @return string $url The URL for the next page.
		 */
		public function get_pagination_link( $direction = 'next', $filters = array(), $weeks_offset = null ) {

			$supported_post_types = $this->get_post_types_for_module( $this->module );

			if ( ! isset( $weeks_offset ) ) {
				$weeks_offset = $this->total_weeks;
			} elseif ( 0 == $weeks_offset ) {
				// phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Used for date calculation in calendar context.
				$filters['start_date'] = $this->get_beginning_of_week( date( 'Y-m-d', current_time( 'timestamp' ) ) );
			}

			if ( 'previous' == $direction ) {
				$weeks_offset = '-' . $weeks_offset;
			}

			$filters['start_date'] = date( 'Y-m-d', strtotime( $weeks_offset . ' weeks', strtotime( $filters['start_date'] ) ) );
			$url                   = add_query_arg( $filters, menu_page_url( $this->module->slug, false ) );

			if ( count( $supported_post_types ) > 1 ) {
				$url = add_query_arg( 'cpt', $filters['cpt'], $url );
			}

			return $url;
		}

		/**
		 * Given a day in string format, returns the day at the beginning of that week, which can be the given date.
		 * The beginning of the week is determined by the blog option, 'start_of_week'.
		 *
		 * @see http://www.php.net/manual/en/datetime.formats.date.php for valid date formats
		 *
		 * @param string $date   String representing a date.
		 * @param string $format Date format in which the beginning of the week should be returned.
		 * @param int    $week   Number of weeks we're offsetting the range.
		 * @return string $formatted_start_of_week Beginning of the week.
		 */
		public function get_beginning_of_week( $date, $format = 'Y-m-d', $week = 1 ) {

			$date                        = strtotime( $date );
			$start_of_week               = get_option( 'start_of_week' );
			$day_of_week                 = date( 'w', $date );
			$date                       += ( ( $start_of_week - $day_of_week - 7 ) % 7 ) * 60 * 60 * 24;
			$date                        = strtotime( '+' . ( $week - 1 ) . ' week', $date );
				$formatted_start_of_week = date( $format, $date );
			return $formatted_start_of_week;
		}

		/**
		 * Given a day in string format, returns the day at the end of that week, which can be the given date.
		 * The end of the week is determined by the blog option, 'start_of_week'.
		 *
		 * @see http://www.php.net/manual/en/datetime.formats.date.php for valid date formats
		 *
		 * @param string $date   String representing a date.
		 * @param string $format Date format in which the end of the week should be returned.
		 * @param int    $week   Number of weeks we're offsetting the range.
		 * @return string $formatted_end_of_week End of the week.
		 */
		public function get_ending_of_week( $date, $format = 'Y-m-d', $week = 1 ) {

			$date                  = strtotime( $date );
			$end_of_week           = get_option( 'start_of_week' ) - 1;
			$day_of_week           = date( 'w', $date );
			$date                 += ( ( $end_of_week - $day_of_week + 7 ) % 7 ) * 60 * 60 * 24;
			$date                  = strtotime( '+' . ( $week - 1 ) . ' week', $date );
			$formatted_end_of_week = date( $format, $date );
			return $formatted_end_of_week;
		}

		/**
		 * Human-readable time range for the calendar.
		 *
		 * Shows something like "for October 30th through November 26th" for a four-week period.
		 *
		 * @since 0.7
		 */
		public function calendar_time_range() {

			$first_datetime = strtotime( $this->start_date );
			$first_date     = date_i18n( get_option( 'date_format' ), $first_datetime );
			$total_days     = ( $this->total_weeks * 7 ) - 1;
			$last_datetime  = strtotime( '+' . $total_days . ' days', date( 'U', strtotime( $this->start_date ) ) );
			$last_date      = date_i18n( get_option( 'date_format' ), $last_datetime );
			// translators: %1$s = first date, %2$s = last date.
			echo esc_html( sprintf( __( 'for %1$s through %2$s', 'edit-flow' ), $first_date, $last_date ) );
		}

		/**
		 * Check whether the current user should have the ability to modify the post.
		 *
		 * @since 0.7
		 *
		 * @param object $post The post object we're checking.
		 * @return bool $can Whether or not the current user can modify the post.
		 */
		public function current_user_can_modify_post( $post ) {

			if ( ! $post ) {
				return false;
			}

			$post_type_object = get_post_type_object( $post->post_type );

			// Editors and admins are fine.
			if ( current_user_can( $post_type_object->cap->edit_others_posts, $post->ID ) ) {
				return true;
			}
			// Authors and contributors can move their own stuff if it's not published.
			if ( current_user_can( $post_type_object->cap->edit_post, $post->ID ) && wp_get_current_user()->ID == $post->post_author && ! in_array( $post->post_status, $this->published_statuses ) ) {
				return true;
			}
			// Those who can publish posts can move any of their own stuff.
			if ( current_user_can( $post_type_object->cap->publish_posts, $post->ID ) && wp_get_current_user()->ID == $post->post_author ) {
				return true;
			}

			return false;
		}

		/**
		 * Register settings for notifications so we can partially use the Settings API
		 * We use the Settings API for form generation, but not saving because we have our
		 * own way of handling the data.
		 *
		 * @since 0.7
		 */
		public function register_settings() {

			add_settings_section( $this->module->options_group_name . '_general', false, '__return_false', $this->module->options_group_name );
			add_settings_field( 'post_types', __( 'Post types to show', 'edit-flow' ), array( $this, 'settings_post_types_option' ), $this->module->options_group_name, $this->module->options_group_name . '_general' );
			add_settings_field( 'quick_create_post_type', __( 'Post type to create directly from calendar', 'edit-flow' ), array( $this, 'settings_quick_create_post_type_option' ), $this->module->options_group_name, $this->module->options_group_name . '_general' );
			add_settings_field( 'ics_subscription', __( 'Subscription in iCal or Google Calendar', 'edit-flow' ), array( $this, 'settings_ics_subscription_option' ), $this->module->options_group_name, $this->module->options_group_name . '_general' );
		}

		/**
		 * Choose the post types that should be displayed on the calendar
		 *
		 * @since 0.7
		 */
		public function settings_post_types_option() {
			global $edit_flow;
			$edit_flow->settings->helper_option_custom_post_type( $this->module );
		}

		/**
		 * Choose the post type that should be created on the calendar
		 *
		 * @since 0.8
		 */
		public function settings_quick_create_post_type_option() {

			$allowed_post_types = $this->get_all_post_types();

			echo "<select name='" . esc_attr( $this->module->options_group_name ) . "[quick_create_post_type]'>";
			foreach ( $allowed_post_types as $post_type => $title ) {
				echo "<option value='" . esc_attr( $post_type ) . "' " . selected( $post_type, $this->module->options->quick_create_post_type, false ) . '>' . esc_html( $title ) . '</option>';
			}
			echo '</select>';
		}

		/**
		 * Enable calendar subscriptions via .ics in iCal or Google Calendar
		 *
		 * @since 0.8
		 */
		public function settings_ics_subscription_option() {
			$options = array(
				'off' => __( 'Disabled', 'edit-flow' ),
				'on'  => __( 'Enabled', 'edit-flow' ),
			);
			echo '<select id="ics_subscription" name="' . esc_attr( $this->module->options_group_name ) . '[ics_subscription]">';
			foreach ( $options as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '"';
				echo selected( $this->module->options->ics_subscription, $value );
				echo '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';


			echo '&nbsp;&nbsp;&nbsp;' . wp_kses_post( $this->get_regenerate_link() );

			$regenerate_all_url = add_query_arg( 'action', 'ef_calendar_regenerate_all_calendar_feed_secrets', admin_url( 'index.php' ) );
			$regenerate_all_url = wp_nonce_url( $regenerate_all_url, 'ef-regenerate-all-ics-keys' );
			echo '&nbsp;&nbsp;&nbsp;<a href="' . esc_url( $regenerate_all_url ) . '">' . esc_html__( 'Regenerate calendar feed secrets for all users', 'edit-flow' ) . '</a>';
		}

		/**
		 * Validate the data submitted by the user in calendar settings.
		 *
		 * @since 0.7
		 *
		 * @param array $new_options The new options to validate.
		 * @return array The validated options.
		 */
		public function settings_validate( $new_options ) {

			$options = (array) $this->module->options;

			$options['post_types'] = $this->clean_post_type_options( $new_options['post_types'], $this->module->post_type_support );

			if ( in_array( $new_options['quick_create_post_type'], array_keys( $this->get_all_post_types() ) ) ) {
				$options['quick_create_post_type'] = $new_options['quick_create_post_type'];
			}

			if ( 'on' != $new_options['ics_subscription'] ) {
				$options['ics_subscription'] = 'off';
			} else {
				$options['ics_subscription'] = 'on';
			}

			return $options;
		}

		/**
		 * Settings page for calendar.
		 */
		public function print_configure_view() {
			global $edit_flow;
			?>
		<form class="basic-settings" action="<?php echo esc_url( menu_page_url( $this->module->settings_slug, false ) ); ?>" method="post">
			<?php settings_fields( $this->module->options_group_name ); ?>
			<?php do_settings_sections( $this->module->options_group_name ); ?>
			<?php
				echo '<input id="edit_flow_module_name" name="edit_flow_module_name" type="hidden" value="' . esc_attr( $this->module->name ) . '" />';
			?>
			<?php submit_button(); ?>
		</form>
			<?php
		}

		/**
		 * Ajax callback to insert a post placeholder for a particular date.
		 *
		 * @since 0.8
		 */
		public function handle_ajax_insert_post() {

			// Nonce check.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce value passed directly to wp_verify_nonce().
			if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'ef-calendar-modify' ) ) {
				$this->print_ajax_response( 'error', $this->module->messages['nonce-failed'] );
			}

			// Check that the user has the right capabilities to add posts to the calendar (defaults to 'edit_posts').
			if ( ! current_user_can( $this->create_post_cap ) ) {
				$this->print_ajax_response( 'error', $this->module->messages['invalid-permissions'] );
			}

			if ( empty( $_POST['ef_insert_date'] ) ) {
				$this->print_ajax_response( 'error', __( 'No date supplied.', 'edit-flow' ) );
			}

			// Post type has to be visible on the calendar to create a placeholder.
			if ( ! in_array( $this->module->options->quick_create_post_type, $this->get_post_types_for_module( $this->module ) ) ) {
				$this->print_ajax_response( 'error', __( 'Please change Quick Create to use a post type viewable on the calendar.', 'edit-flow' ) );
			}

			// Sanitize post values.
			$post_title = isset( $_POST['ef_insert_title'] ) ? sanitize_text_field( $_POST['ef_insert_title'] ) : null;

			if ( ! $post_title ) {
				$post_title = __( 'Untitled', 'edit-flow' );
			}

			$post_date = sanitize_text_field( $_POST['ef_insert_date'] );

			$post_status = $this->get_default_post_status();

			// Set new post parameters.
			$post_placeholder = array(
				'post_title'  => $post_title,
				'post_status' => $post_status,
				'post_date'   => date( 'Y-m-d H:i:s', strtotime( $post_date ) ),
				'post_type'   => $this->module->options->quick_create_post_type,
			);

			// By default, adding a post to the calendar won't set the timestamp.
			// If the user desires that to be the behavior, they can set the result of this filter to 'true'.
			// With how WordPress works internally, setting 'post_date_gmt' will set the timestamp.
			/** This filter is documented in modules/calendar/calendar.php */
			if ( apply_filters( 'ef_calendar_allow_ajax_to_set_timestamp', false ) ) {
				$post_placeholder['post_date_gmt'] = get_gmt_from_date( $post_placeholder['post_date'] );
			}

			// Create the post.
			$post_id = wp_insert_post( $post_placeholder );

			if ( $post_id ) {
				$post = get_post( $post_id );

				// Generate the HTML for the post item so it can be injected.
				$post_li_html = $this->generate_post_li_html( $post, $post_date );

				// Announce success and send back the html to inject.
				$this->print_ajax_response( 'success', $post_li_html );
			} else {
				$this->print_ajax_response( 'error', __( 'Post could not be created', 'edit-flow' ) );
			}
		}

		/**
		 * Returns a label of the post type that is quick-created on the calendar.
		 *
		 * Whole labels such as "Add New Post" come translated with the right grammar
		 * for the post type, which a sentence built around its name can't do.
		 *
		 * @param string $label Key of the post type's labels object, such as 'edit_item'.
		 * @return string The label.
		 */
		public function get_quick_create_post_type_label( $label ) {
			$post_type_obj = get_post_type_object( $this->module->options->quick_create_post_type );

			return $post_type_obj && ! empty( $post_type_obj->labels->$label ) ? $post_type_obj->labels->$label : $this->get_quick_create_post_type_name();
		}

		/**
		 * Returns the singular label for the posts that are quick-created on the calendar.
		 *
		 * @return string Singular label for a post-type.
		 */
		public function get_quick_create_post_type_name() {

			$post_type_slug = $this->module->options->quick_create_post_type;
			$post_type_obj  = get_post_type_object( $post_type_slug );

			return $post_type_obj->labels->singular_name ? $post_type_obj->labels->singular_name : $post_type_slug;
		}

		/**
		 * Return the quick edit details for a calendar post via AJAX.
		 *
		 * The details are loaded when a post is opened, instead of being rendered
		 * for every post on the calendar when the page loads.
		 *
		 * @since 0.12.0
		 */
		public function handle_ajax_get_quick_edit() {

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce value passed directly to wp_verify_nonce().
			if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'ef-calendar-modify' ) ) {
				$this->print_ajax_response( 'error', $this->module->messages['nonce-failed'] );
			}

			$post = isset( $_POST['post_id'] ) ? get_post( (int) $_POST['post_id'] ) : null;
			if ( ! $post || ! in_array( $post->post_type, $this->get_post_types_for_module( $this->module ), true ) ) {
				$this->print_ajax_response( 'error', $this->module->messages['missing-post'] );
			}

			// Match what the calendar shows: no trashed or auto-draft posts, and private
			// posts only for users who can read them. The status may not be registered,
			// as the Custom Statuses module can remove draft and pending.
			$status_object = get_post_status_object( $post->post_status );
			if ( $status_object && ( $status_object->internal || ( $status_object->private && ! current_user_can( 'read_post', $post->ID ) ) ) ) {
				$this->print_ajax_response( 'error', $this->module->messages['invalid-permissions'] );
			}

			ob_start();
			$this->get_inner_information( $this->get_post_information_fields( $post ), $post );
			$this->print_ajax_response( 'success', ob_get_clean() );
		}

		/**
		 * Update the metadata from the calendar via AJAX.
		 *
		 * @since 0.8
		 */
		public function handle_ajax_update_metadata() {
			global $wpdb;

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce value passed directly to wp_verify_nonce().
			if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'ef-calendar-modify' ) ) {
				$this->print_ajax_response( 'error', $this->module->messages['nonce-failed'] );
			}

			if ( ! isset( $_POST['post_id'] ) ) {
				$this->print_ajax_response( 'error', $this->module->messages['missing-post'] );
			}

			// Check that we got a proper post.
			$post_id = (int) $_POST['post_id'];
			$post    = get_post( $post_id );

			if ( ! $post ) {
				$this->print_ajax_response( 'error', $this->module->messages['missing-post'] );
			}


			if ( 'page' == $post->post_type ) {
				$edit_check = 'edit_page';
			} else {
				$edit_check = 'edit_post';
			}

			if ( ! current_user_can( $edit_check, $post->ID ) ) {
				$this->print_ajax_response( 'error', $this->module->messages['invalid-permissions'] );
			}

			// Check that the user can modify the post.
			if ( ! $this->current_user_can_modify_post( $post ) ) {
				$this->print_ajax_response( 'error', $this->module->messages['invalid-permissions'] );
			}

			$default_types = array(
				'author',
				'taxonomy',
			);

			$metadata_types = array();

			// Taxonomy edits do not need the Editorial Metadata module, so only its own types depend on it.
			if ( $this->module_enabled( 'editorial_metadata' ) ) {
				$metadata_types = array_keys( EditFlow()->editorial_metadata->get_supported_metadata_types() );
			}

			// Update an editorial metadata field.
			$metadata_term = isset( $_POST['metadata_term'] ) ? sanitize_text_field( wp_unslash( $_POST['metadata_term'] ) ) : '';
			$metadata_type = isset( $_POST['metadata_type'] ) ? sanitize_text_field( wp_unslash( $_POST['metadata_type'] ) ) : '';
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Value is sanitized below based on metadata type.
			$incoming_metadata_value = isset( $_POST['metadata_value'] ) ? wp_unslash( $_POST['metadata_value'] ) : '';

			if ( in_array( $metadata_type, $metadata_types, true ) ) {
				// Validate the term slug refers to an existing editorial metadata term before using it in a meta key.
				if ( '' === $metadata_term || ! EditFlow()->editorial_metadata->get_editorial_metadata_term_by( 'slug', $metadata_term ) ) {
					$this->print_ajax_response( 'error', $this->module->messages['update-error'] );
				}

				$post_meta_key = '_ef_editorial_meta_' . $metadata_type . '_' . $metadata_term;

				// Javascript date parsing is terrible, so use strtotime in PHP.
				if ( 'date' === $metadata_type ) {
					$metadata_value = strtotime( sanitize_text_field( $incoming_metadata_value ) );
				} else {
					$metadata_value = sanitize_text_field( $incoming_metadata_value );
				}

				update_post_meta( $post->ID, $post_meta_key, $metadata_value );
				$response = 'success';
			} else {
				switch ( $metadata_type ) {
					case 'taxonomy hierarchical':
					case 'taxonomy':
						// Validate that the term refers to a taxonomy registered for this post type.
						if ( '' === $metadata_term || ! in_array( $metadata_term, get_object_taxonomies( $post->post_type ), true ) ) {
							$this->print_ajax_response( 'error', $this->module->messages['update-error'] );
						}

						// Only accept taxonomies the calendar displays (see get_post_information_fields()),
						// and only from users who can assign their terms.
						$taxonomy = get_taxonomy( $metadata_term );
						if ( ! $taxonomy->public || ! $taxonomy->label || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
							$this->print_ajax_response( 'error', $this->module->messages['invalid-permissions'] );
						}

						// Resolve the submitted value(s) to EXISTING term IDs only. This endpoint
						// must not create new terms: passing free-text names to wp_set_post_terms()
						// would let any user who can edit a single post create arbitrary taxonomy
						// terms, which normally requires the taxonomy's term-management capability.
						// A text value holds a comma separated list, the same way it is displayed.
						$incoming_terms = is_array( $incoming_metadata_value ) ? $incoming_metadata_value : explode( ',', $incoming_metadata_value );
						$term_ids       = array();
						foreach ( $incoming_terms as $incoming_term ) {
							$incoming_term = sanitize_text_field( $incoming_term );
							if ( '' === $incoming_term ) {
								continue;
							}
							if ( is_numeric( $incoming_term ) ) {
								$existing_term = get_term( (int) $incoming_term, $metadata_term );
							} else {
								$existing_term = get_term_by( 'slug', sanitize_title( $incoming_term ), $metadata_term );
								if ( ! $existing_term ) {
									$existing_term = get_term_by( 'name', $incoming_term, $metadata_term );
								}
							}
							if ( $existing_term instanceof WP_Term ) {
								$term_ids[] = (int) $existing_term->term_id;
							} else {
								// A non-empty value matching no existing term: reject rather than create one.
								$this->print_ajax_response( 'error', $this->module->messages['update-error'] );
							}
						}

						// wp_set_post_categories() falls back to the default category when none are left, like the editor does.
						if ( 'category' === $metadata_term ) {
							$response = wp_set_post_categories( $post->ID, $term_ids, false );
						} else {
							$response = wp_set_post_terms( $post->ID, $term_ids, $metadata_term, false );
						}

						// Send back the saved term names, which can differ from the input (like the default category).
						if ( ! is_wp_error( $response ) ) {
							$incoming_metadata_value = implode( ', ', wp_get_post_terms( $post->ID, $metadata_term, array( 'fields' => 'names' ) ) );
						}
						break;
					default:
						$response = new WP_Error( 'invalid-type', __( 'Invalid metadata type', 'edit-flow' ) );
						break;
				}
			}

			// Assuming we've got to this point, just regurgitate the value.
			if ( ! is_wp_error( $response ) ) {
				$this->print_ajax_response( 'success', $incoming_metadata_value );
			} else {
				$this->print_ajax_response( 'error', __( 'Metadata could not be updated.', 'edit-flow' ) );
			}
		}

		/**
		 * Get the filter names used in calendar queries.
		 *
		 * @return array Filter names.
		 */
		public function calendar_filters() {
			$select_filter_names = array();

			$select_filter_names['post_status'] = 'post_status';
			$select_filter_names['cat']         = 'cat';
			$select_filter_names['author']      = 'author';
			$select_filter_names['type']        = 'cpt';

			/**
			 * Filters the query string parameters the iCal feed reads to narrow its posts.
			 *
			 * The calendar screen doesn't use it. The feed always ignores 'post_status' and
			 * 'author', and ignores any name it has no sanitizer for, so this filter can remove
			 * parameters but can't add new ones.
			 *
			 * @since 0.8
			 *
			 * @param array $select_filter_names Parameter names. Default array( 'post_status' => 'post_status',
			 *                                   'cat' => 'cat', 'author' => 'author', 'type' => 'cpt' ).
			 */
			return apply_filters( 'ef_calendar_filter_names', $select_filter_names );
		}

		/**
		 * Sanitize a $_GET or similar filter being used on the calendar.
		 *
		 * @since 0.8
		 *
		 * @param string $key         Filter being sanitized.
		 * @param string $dirty_value Value to be sanitized.
		 * @return string|int|false $sanitized_value Safe to use value.
		 */
		public function sanitize_filter( $key, $dirty_value ) {

			switch ( $key ) {
				case 'post_status':
					// Whitelist-based validation for this parameter.
					$valid_statuses   = wp_list_pluck( $this->get_calendar_post_stati(), 'name' );
					$valid_statuses[] = 'unpublish';

					if ( in_array( $dirty_value, $valid_statuses ) ) {
						return $dirty_value;
					} else {
						return '';
					}
				case 'cpt':
					$cpt                  = sanitize_key( $dirty_value );
					$supported_post_types = $this->get_post_types_for_module( $this->module );
					if ( $cpt && in_array( $cpt, $supported_post_types ) ) {
						return $cpt;
					} else {
						return '';
					}
				case 'start_date':
					return date( 'Y-m-d', strtotime( $dirty_value ) );
				case 'cat':
				case 'author':
					return intval( $dirty_value );
				case 'num_weeks':
					$num_weeks = intval( $dirty_value );
					if ( $num_weeks <= 0 ) {
						return $this->total_weeks;
					} elseif ( $num_weeks > $this->max_weeks ) {
						return $this->max_weeks;
					} else {
						return $num_weeks;
					}
				default:
					return false;
			}
		}

		/**
		 * Cache the post date before update to work around core resetting draft dates.
		 *
		 * The calendar uses 'post_date' field to store the position on the calendar.
		 * If a post has a core post status assigned (e.g. 'draft' or 'pending'), the `post_date`
		 * field will be reset when `wp_update_post()` is used.
		 *
		 * This method temporarily caches the `post_date` field if it needs to be restored.
		 *
		 * @see http://core.trac.wordpress.org/browser/tags/3.7.1/src/wp-includes/post.php#L2998
		 * @uses fix_post_date_on_update_part_two()
		 *
		 * @param int   $post_ID Post ID.
		 * @param array $data    Post data being saved.
		 */
		public function fix_post_date_on_update_part_one( $post_ID, $data ) {

			$post = get_post( $post_ID );

			// `post_date` is only nooped for these three statuses,
			// but don't try to persist if `post_date_gmt` is set.
			if ( ! in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft' ) )
			|| '0000-00-00 00:00:00' !== $post->post_date_gmt
			|| '0000-00-00 00:00:00' !== $data['post_date_gmt'] ) {
				return;
			}

			$this->post_date_cache[ $post_ID ] = $post->post_date;
		}

		/**
		 * Restore the post date after update to work around core resetting draft dates.
		 *
		 * The calendar uses 'post_date' field to store the position on the calendar.
		 * If a post has a core post status assigned (e.g. 'draft' or 'pending'), the `post_date`
		 * field will be reset when `wp_update_post()` is used.
		 *
		 * This method restores the `post_date` field if it needs to be restored.
		 *
		 * @see http://core.trac.wordpress.org/browser/tags/3.7.1/src/wp-includes/post.php#L2998
		 * @uses fix_post_date_on_update_part_one()
		 *
		 * @param int     $post_ID     Post ID.
		 * @param WP_Post $post_after  Post object after the update.
		 * @param WP_Post $post_before Post object before the update.
		 */
		public function fix_post_date_on_update_part_two( $post_ID, $post_after, $post_before ) {
			global $wpdb;

			if ( empty( $this->post_date_cache[ $post_ID ] ) ) {
				return;
			}

			$post_date = $this->post_date_cache[ $post_ID ];
			unset( $this->post_date_cache[ $post_ID ] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Core workaround for custom status date handling.
			$wpdb->update( $wpdb->posts, array( 'post_date' => $post_date ), array( 'ID' => $post_ID ) );
			clean_post_cache( $post_ID );
		}

		/**
		 * Returns a list of custom status objects used by the calendar.
		 *
		 * @return array An array of StdClass objects representing statuses.
		 */
		public function get_calendar_post_stati() {
			$post_stati            = get_post_stati( array(), 'object' );
			$custom_status_slugs   = wp_list_pluck( $this->get_post_statuses(), 'slug' );
			$custom_status_slugs[] = 'future';
			$custom_status_slugs[] = 'publish';

			$custom_status_slug_keys = array_flip( $custom_status_slugs );

			$final_statuses = [];

			foreach ( $post_stati as $status ) {
				if ( isset( $custom_status_slug_keys[ $status->name ] ) ) {
					$final_statuses[] = $status;
				}
			}

			/**
			 * Filters the post statuses the calendar knows about.
			 *
			 * The list populates the status filter dropdown, validates the status filter value,
			 * sets the order of posts within each day, and defines which statuses the
			 * "Unpublished" filter option covers. Each object needs at least 'name' and 'label'.
			 *
			 * @since 0.9.5
			 *
			 * @param object[] $final_statuses Post status objects. Default Edit Flow's custom statuses,
			 *                                 plus 'future' and 'publish'.
			 */
			return apply_filters( 'ef_calendar_post_stati', $final_statuses );
		}

		/**
		 * Get users for the calendar dropdown filter.
		 *
		 * @return array Array of WP_User objects.
		 */
		public function get_calendar_users() {
			// Only the ID and display name are used, so skip loading every user's meta and capabilities.
			$users_args = array(
				'orderby' => 'display_name',
				'order'   => 'ASC',
				'blog_id' => get_current_blog_id(),
				'fields'  => array( 'ID', 'display_name' ),
			);

			/**
			 * Filters the get_users() arguments for the calendar's author filter dropdown.
			 *
			 * The calendar reads 'ID' and 'display_name' from each user, so don't set 'fields'
			 * to a single field.
			 *
			 * @since 0.9.6
			 *
			 * @param array $users_args get_users() arguments. Default orders by display name and
			 *                          limits to the current site.
			 */
			$users_args = apply_filters( 'ef_calendar_dropdown_users_args', $users_args );

			return get_users( $users_args );
		}

		/**
		 * Get categories for the calendar dropdown filter.
		 *
		 * @return array Array of term objects.
		 */
		public function get_calendar_categories() {
			$categories_args = array(
				'orderby'      => 'id',
				'order'        => 'ASC',
				'hide_empty'   => 0,
				'hierarchical' => 0,
				'taxonomy'     => 'category',
			);

			return get_terms( $categories_args );
		}

		/**
		 * Get the frontend configuration for the calendar React component.
		 *
		 * @return array Configuration array for the frontend.
		 */
		public function get_calendar_frontend_config() {
			global $wp_version;

			$all_post_types = get_post_types( null, 'objects' );

			$config = array(
				'POST_STATI'        => $this->get_calendar_post_stati(),
				'USERS'             => array_map(
					function ( $item ) {
						return array(
							'id'           => (int) $item->ID,
							'display_name' => $item->display_name,
						);
					},
					$this->get_calendar_users()
				),
				'CATEGORIES'        => $this->get_calendar_categories(),
				'POST_TYPES'        => array_map( function ( $item ) use ( $all_post_types ) {
					return $all_post_types[ $item ];
				}, $this->get_post_types_for_module( $this->module ) ),
				'NUM_WEEKS'         => array(
					'MAX'     => $this->max_weeks,
					'DEFAULT' => $this->total_weeks,
				),
				// phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Used for date calculation in calendar context.
				'BEGINNING_OF_WEEK' => $this->get_beginning_of_week( date( 'Y-m-d', current_time( 'timestamp' ) ) ),
				'FILTERS'           => $this->get_filters(),
				'PAGE_URL'          => menu_page_url( $this->module->slug, false ),
				'WP_VERSION'        => $wp_version,
			);

			/**
			 * Filters the configuration passed to the calendar's React header and filter controls.
			 *
			 * Runs when the calendar screen's scripts are enqueued. The result is printed as the
			 * `EF_CALENDAR` JavaScript global, so it must be encodable as JSON. Keep the default
			 * keys: the React controls read them.
			 *
			 * @since 0.9.6
			 *
			 * @param array $config Keys 'POST_STATI', 'USERS', 'CATEGORIES', 'POST_TYPES', 'NUM_WEEKS',
			 *                      'BEGINNING_OF_WEEK', 'FILTERS', 'PAGE_URL' and 'WP_VERSION'.
			 */
			return apply_filters( 'ef_calendar_frontend_config', $config );
		}
	} // EF_Calendar

} // End class_exists check for EF_Calendar.
