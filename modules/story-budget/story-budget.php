<?php
/**
 * Story Budget module for Edit Flow.
 *
 * This class displays a budgeting system for an editorial desk's publishing workflow.
 *
 * @package EditFlow
 * @author sbressler
 */

/**
 * Story Budget module class for Edit Flow.
 */
class EF_Story_Budget extends EF_Module {

	/**
	 * Taxonomy used for the story budget.
	 *
	 * @var string
	 */
	public $taxonomy_used = 'category';

	/**
	 * The module object.
	 *
	 * @var object
	 */
	public $module;

	/**
	 * Number of columns to display.
	 *
	 * @var int
	 */
	public $num_columns = 0;

	/**
	 * Maximum number of columns allowed.
	 *
	 * @var int
	 */
	public $max_num_columns;

	/**
	 * Whether there are no matching posts.
	 *
	 * @var bool
	 */
	public $no_matching_posts = true;

	/**
	 * Terms to display.
	 *
	 * @var array
	 */
	public $terms = array();

	/**
	 * User filters.
	 *
	 * @var array
	 */
	public $user_filters;

	// phpcs:ignore Generic.NamingConventions.UpperCaseConstantName.ClassConstantNotUpperCase
	const screen_id = 'dashboard_page_story-budget';

	// phpcs:ignore Generic.NamingConventions.UpperCaseConstantName.ClassConstantNotUpperCase
	const usermeta_key_prefix = 'ef_story_budget_';

	// phpcs:ignore Generic.NamingConventions.UpperCaseConstantName.ClassConstantNotUpperCase
	const default_num_columns = 1;

	/**
	 * Whether to show excerpts.
	 *
	 * @var bool
	 */
	public $show_excerpts = false;

	/**
	 * Whether to hide empty terms.
	 *
	 * @var bool
	 */
	public $hide_empty_terms = false;

	/**
	 * Term columns configuration.
	 *
	 * @var array
	 */
	private $term_columns;

	/**
	 * Register the module with Edit Flow but don't do anything else.
	 */
	public function __construct() {

		$this->module_url = $this->get_module_url( __FILE__ );
		// Register the module with Edit Flow.
		$args         = array(
			'title'                => __( 'Story Budget', 'edit-flow' ),
			// translators: %s is a link to the story budget page.
			'short_description'    => sprintf( __( 'View the status of all your content <a href="%s">at a glance</a>.', 'edit-flow' ), esc_url( admin_url( 'index.php?page=story-budget' ) ) ),
			'extended_description' => __( 'Use the story budget to see how content on your site is progressing. Filter by specific categories or date ranges to see details about each post in progress.', 'edit-flow' ),
			'module_url'           => $this->module_url,
			'img_url'              => $this->module_url . 'lib/story_budget_s128.png',
			'slug'                 => 'story-budget',
			'default_options'      => array(
				'enabled' => 'on',
			),
			'configure_page_cb'    => false,
			'autoload'             => false,
		);
		$this->module = EditFlow()->register_module( 'story_budget', $args );
	}

	/**
	 * Initialize the rest of the stuff in the class if the module is active.
	 */
	public function init() {

		/**
		 * Filters the capability a user needs to use the Story Budget.
		 *
		 * Checked when the module initializes: a user without it gets no Story Budget
		 * menu item, page, Screen Options panel or form handling. The filter is applied
		 * again for the Dashboard > Story Budget menu item, so return the same value
		 * each time.
		 *
		 * @since 0.6
		 *
		 * @param string $cap Capability name. Default 'ef_view_story_budget'.
		 */
		$view_story_budget_cap = apply_filters( 'ef_view_story_budget_cap', 'ef_view_story_budget' );
		if ( ! current_user_can( $view_story_budget_cap ) ) {
			return;
		}

		$this->num_columns      = $this->get_num_columns();
		$this->show_excerpts    = $this->get_show_excerpts();
		$this->hide_empty_terms = $this->get_hide_empty_terms();
		/**
		 * Filters the largest number of columns a user can pick under Screen Options.
		 *
		 * Bounds the Screen Options choices and the generated layout CSS. Must return
		 * a positive integer.
		 *
		 * @since 0.6
		 *
		 * @param int $max Maximum number of columns. Default 3.
		 */
		$this->max_num_columns = apply_filters( 'ef_story_budget_max_num_columns', 3 );

		/**
		 * Filters the taxonomy that groups the Story Budget.
		 *
		 * Each top-level term of this taxonomy gets its own box, listing posts in that
		 * term or any of its children. The term dropdown in the filter bar lists terms
		 * from this taxonomy too, but submits its value as the `cat` query argument.
		 *
		 * @since 0.7.4
		 *
		 * @param string $taxonomy Taxonomy name. Default 'category'.
		 */
		$this->taxonomy_used = apply_filters( 'ef_story_budget_taxonomy_used', $this->taxonomy_used );

		add_action( 'admin_init', array( $this, 'handle_form_date_range_change' ) );
		add_action( 'admin_init', array( $this, 'handle_filter_reset' ) );
		add_action( 'admin_init', array( $this, 'add_screen_options_panel' ) );
		// Register the columns of data appearing on every term. This is hooked into admin_init
		// so other Edit Flow modules can register their filters if needed.
		add_action( 'admin_init', array( $this, 'register_term_columns' ) );

		add_action( 'admin_menu', array( $this, 'action_admin_menu' ) );
		// Load necessary scripts and stylesheets.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'action_enqueue_admin_styles' ) );
	}

	/**
	 * Give users the appropriate permissions to view the story budget the first time the module is loaded.
	 *
	 * @since 0.7
	 */
	public function install() {

		$story_budget_roles = array(
			'administrator' => array( 'ef_view_story_budget' ),
			'editor'        => array( 'ef_view_story_budget' ),
			'author'        => array( 'ef_view_story_budget' ),
			'contributor'   => array( 'ef_view_story_budget' ),
		);
		foreach ( $story_budget_roles as $role => $caps ) {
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
			// Migrate whether the story budget was enabled or not and clean up old option.
			$enabled = get_option( 'edit_flow_story_budget_enabled' ) ? 'on' : 'off';
			$edit_flow->update_module_option( $this->module->name, 'enabled', $enabled );
			delete_option( 'edit_flow_story_budget_enabled' );

			// Technically we've run this code before so we don't want to auto-install new data.
			$edit_flow->update_module_option( $this->module->name, 'loaded_once', true );
		}
	}

	/**
	 * Include the story budget link in the admin menu.
	 *
	 * @uses add_submenu_page()
	 */
	public function action_admin_menu() {
		/** This filter is documented in modules/story-budget/story-budget.php */
		add_submenu_page( 'index.php', __( 'Story Budget', 'edit-flow' ), __( 'Story Budget', 'edit-flow' ), apply_filters( 'ef_view_story_budget_cap', 'ef_view_story_budget' ), $this->module->slug, array( $this, 'story_budget' ) );
	}

	/**
	 * Enqueue necessary admin scripts only on the story budget page.
	 *
	 * @uses enqueue_admin_script()
	 */
	public function enqueue_admin_scripts() {
		global $current_screen;

		if ( self::screen_id != $current_screen->id ) {
			return;
		}

		$num_columns = $this->get_num_columns();
		echo '<script type="text/javascript"> var ef_story_budget_number_of_columns="' . esc_js( $this->num_columns ) . '";</script>';

		$this->enqueue_datepicker_resources();
		wp_enqueue_script( 'edit_flow-story_budget', $this->module_url . 'lib/story-budget.js', array( 'edit_flow-date_picker' ), EDIT_FLOW_VERSION, true );
	}

	/**
	 * Enqueue a screen and print stylesheet for the story budget.
	 */
	public function action_enqueue_admin_styles() {
		global $current_screen;

		if ( self::screen_id != $current_screen->id ) {
			return;
		}

		wp_enqueue_style( 'edit_flow-story_budget-styles', $this->module_url . 'lib/story-budget.css', false, EDIT_FLOW_VERSION, 'screen' );
		wp_enqueue_style( 'edit_flow-story_budget-print-styles', $this->module_url . 'lib/story-budget-print.css', false, EDIT_FLOW_VERSION, 'print' );
	}

	/**
	 * Register the columns of information that appear for each term module.
	 * Modeled after how WP_List_Table works, but focused on hooks instead of OOP extending
	 *
	 * @since 0.7
	 */
	public function register_term_columns() {

		$term_columns = array(
			'title'         => __( 'Title', 'edit-flow' ),
			'status'        => __( 'Status', 'edit-flow' ),
			'author'        => __( 'Author', 'edit-flow' ),
			'post_date'     => __( 'Post Date', 'edit-flow' ),
			'post_modified' => __( 'Last Modified', 'edit-flow' ),
		);

		/**
		 * Filters the columns of the table inside each Story Budget term box.
		 *
		 * Runs on `admin_init` on every admin request for users who can see the Story
		 * Budget. Edit Flow fills `title`, `status`, `author`, `post_date` and
		 * `post_modified` itself; fill any other column with
		 * {@see 'ef_story_budget_term_column_value'}.
		 *
		 * @since 0.7
		 *
		 * @param array $term_columns Column key => translated column heading. Default
		 *                            columns are 'title', 'status', 'author', 'post_date'
		 *                            and 'post_modified'.
		 */
		$term_columns       = apply_filters( 'ef_story_budget_term_columns', $term_columns );
		$this->term_columns = $term_columns;
	}

	/**
	 * Handle a request to reset filters.
	 *
	 * @since 0.10
	 *
	 * phpcs:disable WordPress.Security.NonceVerification.Recommended -- Routing guards run before the nonce is verified below.
	 */
	public function handle_filter_reset() {
		if ( ! isset( $_GET['page'] ) || 'story-budget' !== $_GET['page'] ) {
			return;
		}

		if ( ! isset( $_GET['reset-filters'] ) || '1' !== $_GET['reset-filters'] ) {
			return;
		}

		// Resetting filters writes the current user's filter meta, so require a nonce.
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'ef-story-budget-reset-filters' ) ) {
			wp_die( esc_html( $this->module->messages['nonce-failed'] ) );
		}

		$current_user = wp_get_current_user();

		// Clear filter values from user meta, preserving date settings.
		$existing_filters = $this->get_user_meta( $current_user->ID, self::usermeta_key_prefix . 'filters', true );

		$user_filters = array(
			'post_status' => '',
			'cat'         => '',
			'author'      => '',
			'start_date'  => isset( $existing_filters['start_date'] ) ? $existing_filters['start_date'] : null,
			'number_days' => isset( $existing_filters['number_days'] ) ? $existing_filters['number_days'] : null,
		);

		$this->update_user_meta( $current_user->ID, self::usermeta_key_prefix . 'filters', $user_filters );

		// Redirect to clean URL without the reset-filters param.
		wp_safe_redirect( menu_page_url( $this->module->slug, false ) );
		exit;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	/**
	 * Handle a form submission to change the user's date range on the budget.
	 *
	 * @since 0.7
	 */
	public function handle_form_date_range_change() {
		if ( ! isset( $_POST['ef-story-budget-range-submit'] ) || ! isset( $_POST['ef-story-budget-number-days'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonces don't need sanitization, just verification.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'change-date' ) ) {
			wp_die( esc_html( $this->module->messages['nonce-failed'] ) );
		}

		$current_user     = wp_get_current_user();
		$existing_filters = $this->get_user_meta( $current_user->ID, self::usermeta_key_prefix . 'filters', true );

		// Use form values, but preserve start_date if hidden field is empty.
		$start_date = ! empty( $_POST['ef-story-budget-start-date_hidden'] )
			? sanitize_text_field( $_POST['ef-story-budget-start-date_hidden'] )
			: ( isset( $existing_filters['start_date'] ) ? $existing_filters['start_date'] : current_time( 'Y-m-d' ) );

		$new_filters = array(
			'start_date'  => $start_date,
			'number_days' => (int) $_POST['ef-story-budget-number-days'],
		);

		$user_filters = $this->update_user_filters_from_form_date_range_change( $current_user, $new_filters );

		$this->update_user_meta( $current_user->ID, self::usermeta_key_prefix . 'filters', $user_filters );

		wp_safe_redirect( menu_page_url( $this->module->slug, false ) );
		exit;
	}

	/**
	 * Handles updating the users.
	 *
	 * @param WP_User $current_user The current user.
	 * @param array   $new_filters  The new filters to apply.
	 * @return array The updated filters.
	 */
	public function update_user_filters_from_form_date_range_change( $current_user, $new_filters ) {
		$existing_filters = $this->get_user_meta( $current_user->ID, self::usermeta_key_prefix . 'filters', true );
		// get_user_meta() returns an empty string when no filters are stored yet; treat that
		// as an empty set so the date keys below can be assigned without a string-offset error.
		if ( ! is_array( $existing_filters ) ) {
			$existing_filters = array();
		}

		// Default start date value.
		if ( isset( $new_filters['start_date'] ) ) {
			// Validate that it's a legitimate date.
			$valid_date = DateTime::createFromFormat( 'Y-m-d', $new_filters['start_date'] );

			if ( false === $valid_date ) {
				$start_date = date_i18n( 'Y-m-d' );
			} else {
				$start_date = $valid_date->format( 'Y-m-d' );
			}

			// Set the start_date filter (to new value or default).
			$existing_filters['start_date'] = $start_date;
		}

		if ( isset( $new_filters['number_days'] ) ) {
			$new_filters['number_days'] = intval( $new_filters['number_days'] );
			// Enforce min 1 and max 30.
			$existing_filters['number_days'] = max( 1, min( 30, $new_filters['number_days'] ) );
		}

		return $existing_filters;
	}

	/**
	 * Get the number of columns to show on the story budget
	 */
	public function get_num_columns() {

		if ( empty( $this->num_columns ) ) {
			$current_user      = wp_get_current_user();
			$this->num_columns = $this->get_user_meta( $current_user->ID, self::usermeta_key_prefix . 'screen_columns', true );
			// If usermeta didn't have a value already, use a default value and insert into DB.
			if ( empty( $this->num_columns ) ) {
				$this->num_columns = self::default_num_columns;
				$this->save_column_prefs( array( self::usermeta_key_prefix . 'screen_columns' => $this->num_columns ) );
			}
		}
		return $this->num_columns;
	}

	/**
	 * Get the user's preference for showing excerpts.
	 *
	 * @return bool Whether to show excerpts.
	 */
	public function get_show_excerpts() {
		$current_user = wp_get_current_user();
		$show         = $this->get_user_meta( $current_user->ID, self::usermeta_key_prefix . 'show_excerpts', true );
		return (bool) $show;
	}

	/**
	 * Get the user's preference for hiding empty categories.
	 *
	 * @return bool Whether to hide empty categories.
	 */
	public function get_hide_empty_terms() {
		$current_user = wp_get_current_user();
		$hide         = $this->get_user_meta( $current_user->ID, self::usermeta_key_prefix . 'hide_empty_terms', true );
		return (bool) $hide;
	}

	/**
	 * Add module options to the screen panel
	 *
	 * @since 0.8.3
	 */
	public function add_screen_options_panel() {
		require_once EDIT_FLOW_ROOT . '/common/php/screen-options.php';
		add_screen_options_panel( self::usermeta_key_prefix . 'screen_columns', __( 'Screen Layout', 'edit-flow' ), array( $this, 'print_column_prefs' ), self::screen_id, array( $this, 'save_column_prefs' ), true );
	}

	/**
	 * Print column number preferences for screen options
	 */
	public function print_column_prefs() {
		$return_val = __( 'Number of Columns: ', 'edit-flow' );
		for ( $i = 1; $i <= $this->max_num_columns; ++$i ) {
			$return_val .= "<label><input type='radio' name='" . esc_attr( self::usermeta_key_prefix ) . "screen_columns' value='" . esc_attr( $i ) . "' " . checked( $this->get_num_columns(), $i, false ) . ' />&nbsp;' . esc_attr( $i ) . "</label>\n";
		}

		$return_val .= '<br /><br />';
		$return_val .= "<label><input type='checkbox' name='" . esc_attr( self::usermeta_key_prefix ) . "show_excerpts' value='1' " . checked( $this->get_show_excerpts(), true, false ) . ' />&nbsp;' . esc_html__( 'Show post excerpts', 'edit-flow' ) . "</label>\n";

		$return_val .= '<br />';
		$return_val .= "<label><input type='checkbox' name='" . esc_attr( self::usermeta_key_prefix ) . "hide_empty_terms' value='1' " . checked( $this->get_hide_empty_terms(), true, false ) . ' />&nbsp;' . esc_html__( 'Hide empty categories', 'edit-flow' ) . "</label>\n";

		return $return_val;
	}

	/**
	 * Save the current user's screen preferences.
	 *
	 * @param array $posted_fields The posted fields.
	 */
	public function save_column_prefs( $posted_fields ) {
		$current_user = wp_get_current_user();

		// Save columns preference.
		$columns_key       = self::usermeta_key_prefix . 'screen_columns';
		$this->num_columns = isset( $posted_fields[ $columns_key ] ) ? (int) $posted_fields[ $columns_key ] : self::default_num_columns;
		$this->update_user_meta( $current_user->ID, $columns_key, $this->num_columns );

		// Save excerpts preference.
		$excerpts_key        = self::usermeta_key_prefix . 'show_excerpts';
		$this->show_excerpts = ! empty( $posted_fields[ $excerpts_key ] );
		$this->update_user_meta( $current_user->ID, $excerpts_key, $this->show_excerpts ? 1 : 0 );

		// Save hide empty terms preference.
		$hide_empty_key         = self::usermeta_key_prefix . 'hide_empty_terms';
		$this->hide_empty_terms = ! empty( $posted_fields[ $hide_empty_key ] );
		$this->update_user_meta( $current_user->ID, $hide_empty_key, $this->hide_empty_terms ? 1 : 0 );
	}

	/**
	 * Create the story budget view. This calls lots of other methods to do its work. This will
	 * ouput any messages, create the table navigation, then print the columns based on
	 * get_num_columns(), which will in turn print the stories themselves.
	 */
	public function story_budget() {

		// Update the current user's filters with the variables set in $_GET.
		$this->user_filters = $this->update_user_filters();

		/**
		 * Filters the terms shown as boxes on the Story Budget.
		 *
		 * Use it to reorder, remove or add boxes. A box is printed for each term, in
		 * array order, and each term needs `term_id` and `name`.
		 *
		 * @since 0.6.3
		 * @since 0.11.2 Holds only the chosen term when one is chosen in the term filter.
		 *
		 * @param WP_Term[] $terms Top-level terms of the Story Budget taxonomy, ordered by
		 *                         name, including empty ones, or the term chosen in the
		 *                         term filter.
		 */
		$this->terms = apply_filters( 'ef_story_budget_filter_terms', $this->get_terms_to_show() );

		$wrap_classes = 'wrap';
		if ( $this->show_excerpts ) {
			$wrap_classes .= ' show-excerpts';
		}
		if ( $this->hide_empty_terms ) {
			$wrap_classes .= ' hide-empty-terms';
		}
		?>
		<div class="<?php echo esc_attr( $wrap_classes ); ?>" id="ef-story-budget-wrap">
			<div id="ef-story-budget-title">
				<?php echo '<img src="' . esc_url( $this->module->img_url ) . '" class="module-icon icon32" />'; ?>
				<h2><?php esc_html_e( 'Story Budget', 'edit-flow' ); ?></h2>
			</div><!-- /Story Budget Title -->
			<?php $this->print_messages(); ?>
			<?php $this->table_navigation(); ?>
			<div class="metabox-holder">
				<?php
					echo '<div class="postbox-container columns-number-' . absint( $this->num_columns ) . '">';
				foreach ( (array) $this->terms as $term ) {
					$this->print_term( $term );
				}

					echo '</div>';
				?>
				<style>
					<?php
					for ( $i = 1; $i <= $this->max_num_columns; ++$i ) {
						// Account for gap: each column needs (gap * (n-1) / n) less width.
						$gap_adjustment = ( 10 * ( $i - 1 ) ) / $i;
						?>
					.columns-number-<?php echo (int) $i; ?> .postbox {
						flex-basis: calc(<?php echo floatval( 100 / $i ); ?>% - <?php echo floatval( $gap_adjustment ); ?>px);
						flex-grow: 0;
						flex-shrink: 1;
						min-width: 0;
					}
						<?php
					}
					?>
				</style>
			</div>
		</div>
		<?php
	}

	/**
	 * Allow the user to define the date range in a new and exciting way
	 *
	 * @since 0.7
	 */
	public function story_budget_time_range() {
		?>
		<form method="POST" action="<?php echo esc_url( menu_page_url( $this->module->slug, false ) ); ?>" id="ef-story-budget-date-form">
			<label for="ef-story-budget-start-date">
				<span class="screen-reader-text"><?php esc_html_e( 'Start date', 'edit-flow' ); ?></span>
				<input type="text" id="ef-story-budget-start-date" name="ef-story-budget-start-date" size="12" autocomplete="off" class="date-pick" value="<?php echo esc_attr( date_i18n( get_option( 'date_format' ), strtotime( $this->user_filters['start_date'] ) ) ); ?>" />
			</label>
			<input type="hidden" id="ef-story-budget-start-date_hidden" name="ef-story-budget-start-date_hidden" />
			<label for="ef-story-budget-number-days">
				<span class="screen-reader-text"><?php esc_html_e( 'Number of days', 'edit-flow' ); ?></span>
				<input type="number" id="ef-story-budget-number-days" name="ef-story-budget-number-days" min="1" max="30" value="<?php echo esc_attr( $this->user_filters['number_days'] ); ?>" />
			</label>
			<?php echo esc_html( _n( 'day', 'days', $this->user_filters['number_days'], 'edit-flow' ) ); ?>
			<button id="ef-story-budget-range-submit" name="ef-story-budget-range-submit" type="submit" class="button-secondary"><?php esc_html_e( 'Update', 'edit-flow' ); ?></button>
			<?php wp_nonce_field( 'change-date', 'nonce', 'change-date-nonce', true ); ?>
		</form>
		<?php
	}

	/**
	 * Get the terms to show a box for: the term chosen in the filter, or every top-level term.
	 *
	 * @return array Term objects.
	 */
	public function get_terms_to_show() {
		if ( ! empty( $this->user_filters['cat'] ) ) {
			$term = get_term( (int) $this->user_filters['cat'], $this->taxonomy_used );
			if ( $term instanceof WP_Term ) {
				return array( $term );
			}
		}

		// Get all of the terms from the taxonomy, regardless whether there are published posts.
		$terms = get_terms(
			array(
				'taxonomy'   => $this->taxonomy_used,
				'orderby'    => 'name',
				'order'      => 'asc',
				'hide_empty' => 0,
				'parent'     => 0,
			)
		);

		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Get all of the posts for a given term based on filters.
	 *
	 * @param object $term The term we're getting posts for.
	 * @param array  $args Optional. Additional query arguments.
	 * @return array $term_posts An array of post objects for the term.
	 */
	public function get_posts_for_term( $term, $args = null ) {

		/**
		 * Filters the most posts shown in each Story Budget term box.
		 *
		 * Used as `posts_per_page` for each term's query.
		 *
		 * @since 0.7
		 *
		 * @param int $limit Posts per term box. Default 200.
		 */
		$defaults = array(
			'post_status'    => null,
			'author'         => null,
			'posts_per_page' => apply_filters( 'ef_story_budget_max_query', 200 ),
			'no_found_rows'  => true,
		);
		$args     = array_merge( $defaults, $args );

		// The term filter is applied through the term's own box, below. Passed through as
		// 'cat', WP_Query would read it as a category ID whatever the taxonomy.
		unset( $args['cat'] );

		// Filter to the term and any children if it's hierarchical.
		$arg_terms = array(
			$term->term_id,
		);
		$arg_terms = array_merge( $arg_terms, get_term_children( $term->term_id, $this->taxonomy_used ) );
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required for category/term filtering.
		$args['tax_query'] = array(
			array(
				'taxonomy' => $this->taxonomy_used,
				'field'    => 'id',
				'terms'    => $arg_terms,
				'operator' => 'IN',
			),
		);

		// Unpublished as a status is just an array of everything but 'publish'.
		if ( 'unpublish' == $args['post_status'] ) {
			$args['post_status'] = '';
			$post_stati          = wp_filter_object_list( $this->get_budget_post_stati(), array( 'name' => 'publish' ), 'not' );

			/** This filter is documented in modules/calendar/calendar.php */
			if ( ! apply_filters( 'ef_show_scheduled_as_unpublished', false ) ) {
				$post_stati = wp_filter_object_list( $post_stati, array( 'name' => 'future' ), 'not' );
			}

			$args['post_status'] .= implode( ',', wp_list_pluck( $post_stati, 'name' ) );
		}

		// Filter by post_author if it's set.
		if ( '0' === $args['author'] ) {
			unset( $args['author'] );
		}

		$beginning_date = strtotime( $this->user_filters['start_date'] );
		$days_to_show   = $this->user_filters['number_days'];
		// The range includes the start day, and 'before' is inclusive, so it ends on the last day shown.
		$ending_date = $beginning_date + ( ( $days_to_show - 1 ) * DAY_IN_SECONDS );

		$args['date_query'] = array(
			'after'     => date( 'Y-m-d', $beginning_date ),
			'before'    => date( 'Y-m-d', $ending_date ),
			'inclusive' => true,
		);

		/**
		 * Filters the WP_Query arguments for one Story Budget term box.
		 *
		 * Runs once per term box on each page load.
		 *
		 * @since 0.8
		 * @since 0.11.2 No longer includes `cat`, which the term's box already applies.
		 *
		 * @param array $args Query arguments. Includes the user's filters (`post_status`,
		 *                    `author` and any keys added through
		 *                    {@see 'ef_story_budget_filter_values'}), `posts_per_page`, a
		 *                    `tax_query` for the term and its children, and a
		 *                    `date_query` for the chosen date range.
		 */
		$args = apply_filters( 'ef_story_budget_posts_query_args', $args );

		// Restrict users who cannot edit others' posts to their own, mirroring the core
		// posts list (edit.php). The budget renders in an admin context, where WP_Query
		// would otherwise return every author's unpublished posts; without this the
		// status, author, title and date columns disclose other users' drafts, pending
		// and scheduled posts to lower-privileged roles (e.g. Contributors). Applied
		// after the filter above so it cannot be bypassed by a query-args filter.
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			$args['author'] = get_current_user_id();
		}

		$term_posts_query_results = new WP_Query( $args );

		$term_posts = array();
		while ( $term_posts_query_results->have_posts() ) {
			$term_posts_query_results->the_post();
			global $post;
			$term_posts[] = $post;
		}

		return $term_posts;
	}


	/**
	 * Prints the stories in a single term in the story budget.
	 *
	 * @param object $term The term to print.
	 */
	public function print_term( $term ) {
		global $wpdb;
		$posts = $this->get_posts_for_term( $term, $this->user_filters );
		if ( ! empty( $posts ) ) {
			// Don't display the message for $no_matching_posts.
			$this->no_matching_posts = false;
		}

		?>
	<div class="postbox
		<?php
		if ( ! empty( $posts ) ) {
			echo ' postbox-has-posts';}
		?>
	">
		<h3 class='hndle'>
			<span><?php echo esc_html( $term->name ); ?></span>
			<button type="button" class="handlediv" aria-expanded="true" title="<?php esc_attr_e( 'Click to toggle', 'edit-flow' ); ?>">
				<span class="screen-reader-text"><?php esc_html_e( 'Toggle panel', 'edit-flow' ); ?></span>
				<span class="toggle-indicator" aria-hidden="true"></span>
			</button>
		</h3>
		<div class="inside">
			<?php if ( ! empty( $posts ) ) : ?>
			<table class="widefat post fixed story-budget" cellspacing="0">
				<thead>
					<tr>
						<?php foreach ( (array) $this->term_columns as $key => $name ) : ?>
						<th scope="col" id="<?php echo esc_attr( sanitize_key( $key ) ); ?>" class="manage-column column-<?php echo esc_attr( sanitize_key( $key ) ); ?>" ><?php echo esc_html( $name ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tfoot></tfoot>
				<tbody>
				<?php
				foreach ( $posts as $post ) {
					$this->print_post( $post, $term );
				}
				?>
				</tbody>
			</table>
			<?php else : ?>
			<div class="message info"><p><?php esc_html_e( 'There are no posts for this term in the range or filter specified.', 'edit-flow' ); ?></p></div>
			<?php endif; ?>
		</div>
	</div>
		<?php
	}

	/**
	 * Prints a single post within a term in the story budget.
	 *
	 * @param object $post The post to print.
	 * @param object $parent_term The top-level term to which this post belongs.
	 */
	public function print_post( $post, $parent_term ) {
		?>
		<tr id='post-<?php echo esc_attr( $post->ID ); ?>' class='alternate' valign="top">
			<?php
			foreach ( (array) $this->term_columns as $key => $name ) {
				$class = ( 'title' === $key ) ? ' class="post-title"' : '';
				echo '<td' . esc_attr( $class ) . '>';
				if ( method_exists( $this, 'term_column_' . $key ) ) {
					$method = 'term_column_' . $key;
					echo wp_kses_post( $this->$method( $post, $parent_term ) );
				} else {
					echo wp_kses_post( $this->term_column_default( $post, $key, $parent_term ) );
				}
				echo '</td>';
			}
			?>
		</tr>
		<?php
	}

	/**
	 * Default callback for producing the HTML for a term column's single post value
	 * Includes a filter other modules can hook into
	 *
	 * @since 0.7
	 *
	 * @param object $post The post we're displaying.
	 * @param string $column_name Name of the column, as registered with register_term_columns.
	 * @param object $parent_term The parent term for the term column.
	 * @return string $output Output value for the term column.
	 */
	public function term_column_default( $post, $column_name, $parent_term ) {

		// Hook for other modules to get data into columns.
		$column_value = null;
		/**
		 * Filters the content of a Story Budget table cell.
		 *
		 * Runs once per post per column, for every column except `title`. Return the
		 * cell's HTML, or the unchanged column name to fall back to Edit Flow's own
		 * output (or an empty cell for columns Edit Flow doesn't know).
		 *
		 * @since 0.7
		 *
		 * @param string  $column_name The column key. This is also the value being filtered.
		 * @param WP_Post $post        The post in this row.
		 * @param WP_Term $parent_term The term whose box this row is in.
		 */
		$column_value = apply_filters( 'ef_story_budget_term_column_value', $column_name, $post, $parent_term );
		if ( ! is_null( $column_value ) && $column_value != $column_name ) {
			return $column_value;
		}

		switch ( $column_name ) {
			case 'status':
				$status_name = get_post_status_object( $post->post_status );
				return $status_name ? esc_html( $status_name->label ) : '';
			case 'author':
				$post_author = get_userdata( $post->post_author );
				return $post_author ? esc_html( $post_author->display_name ) : '';
			case 'post_date':
				$output = get_the_time( get_option( 'date_format' ), $post->ID );
				// Only show time if it's not midnight (indicating a specific time was set).
				$post_time = get_the_time( 'H:i', $post->ID );
				if ( '00:00' !== $post_time ) {
					$output .= '<br />' . get_the_time( get_option( 'time_format' ), $post->ID );
				}
				return $output;
			case 'post_modified':
				// translators: %s: human-readable time difference.
				return sprintf( esc_html__( '%s ago', 'edit-flow' ), human_time_diff( (int) get_post_modified_time( 'U', true, $post ), time() ) );
			default:
				break;
		}
	}

	/**
	 * Prepare the data for the title term column.
	 *
	 * @since 0.7
	 *
	 * @param object $post        The post object.
	 * @param object $parent_term The parent term for the column.
	 * @return string The HTML output for the title column.
	 */
	public function term_column_title( $post, $parent_term ) {
		$post_title = _draft_or_post_title( $post->ID );

		$post_type_object = get_post_type_object( $post->post_type );
		$can_edit_post    = current_user_can( $post_type_object->cap->edit_post, $post->ID );
		if ( $can_edit_post ) {
			$output = '<strong><a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html( $post_title ) . '</a></strong>';
		} else {
			$output = '<strong>' . esc_html( $post_title ) . '</strong>';
		}

		// Post excerpt/details (toggleable).
		$output .= '<div class="post-details">';
		if ( current_user_can( 'read_post', $post->ID ) ) {
			if ( post_password_required( $post ) ) {
				$output .= '<p class="post-excerpt">' . esc_html__( 'There is no excerpt because this is a protected post.', 'edit-flow' ) . '</p>';
			} elseif ( ! empty( $post->post_excerpt ) ) {
				$output .= '<p class="post-excerpt">' . esc_html( wp_strip_all_tags( $post->post_excerpt ) ) . '</p>';
			} else {
				/**
				 * Filters the number of words shown as an excerpt in the Story Budget.
				 *
				 * Used for posts without a manual excerpt, when the user turns on Show post
				 * excerpts under Screen Options.
				 *
				 * @since 0.10.0
				 *
				 * @param int $length Number of words. Default 20.
				 */
				$excerpt_length = apply_filters( 'ef_story_budget_excerpt_length', 20 );
				$excerpt_more   = apply_filters( 'excerpt_more', ' [&hellip;]' );
				$output        .= '<p class="post-excerpt">' . wp_trim_words( wp_strip_all_tags( $post->post_content ), $excerpt_length, $excerpt_more ) . '</p>';
			}
		}
		$output .= '</div>';

		// Edit or Trash or View.
		$output      .= '<div class="row-actions">';
		$item_actions = array();
		if ( $can_edit_post ) {
			$item_actions['edit'] = '<a title="' . esc_attr__( 'Edit this post', 'edit-flow' ) . '" href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'Edit', 'edit-flow' ) . '</a>';
		}
		if ( EMPTY_TRASH_DAYS > 0 && current_user_can( $post_type_object->cap->delete_post, $post->ID ) ) {
			$item_actions['trash'] = '<a class="submitdelete" title="' . esc_attr__( 'Move this item to the Trash', 'edit-flow' ) . '" href="' . esc_url( get_delete_post_link( $post->ID ) ) . '">' . esc_html__( 'Trash', 'edit-flow' ) . '</a>';
		}

		// Display a View or a Preview link depending on whether the post has been published or not.
		if ( in_array( $post->post_status, array( 'publish' ) ) ) {
			/* translators: %s: post title */
			$item_actions['view'] = '<a href="' . esc_url( get_permalink( $post->ID ) ) . '" title="' . esc_attr( sprintf( __( 'View &#8220;%s&#8221;', 'edit-flow' ), $post_title ) ) . '" rel="permalink">' . esc_html__( 'View', 'edit-flow' ) . '</a>';
		} elseif ( $can_edit_post ) {
			/* translators: %s: post title */
			$item_actions['previewpost'] = '<a href="' . esc_url( apply_filters( 'preview_post_link', add_query_arg( 'preview', 'true', get_permalink( $post->ID ) ), $post ) ) . '" title="' . esc_attr( sprintf( __( 'Preview &#8220;%s&#8221;', 'edit-flow' ), $post_title ) ) . '" rel="permalink">' . esc_html__( 'Preview', 'edit-flow' ) . '</a>';
		}

		/**
		 * Filters the row action links under each post title on the Story Budget.
		 *
		 * Each key becomes the `class` of the link's wrapping `<span>`. Return an empty
		 * array to show no actions.
		 *
		 * @since 0.8
		 *
		 * @param array $item_actions Action key => link HTML. Default, depending on the
		 *                            user's capabilities and the post: 'edit', 'trash',
		 *                            and either 'view' or 'previewpost'.
		 * @param int   $post_id      The post ID.
		 */
		$item_actions = apply_filters( 'ef_story_budget_item_actions', $item_actions, $post->ID );
		if ( count( $item_actions ) ) {
			$output .= '<div class="row-actions">';
			$html    = '';
			foreach ( $item_actions as $class => $item_action ) {
				$html .= '<span class="' . esc_attr( $class ) . '">' . $item_action . '</span> | ';
			}
			$output .= rtrim( $html, '| ' );
			$output .= '</div>';
		}

		return $output;
	}

	/**
	 * Print any messages that should appear based on the action performed.
	 */
	public function print_messages() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only, no state changes.
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Integer cast provides sanitization.
		?>

		<?php
		if ( isset( $_GET['trashed'] ) || isset( $_GET['untrashed'] ) ) {
			echo '<div id="trashed-message" class="updated"><p>';

			// Following mostly stolen from edit.php.

			if ( isset( $_GET['trashed'] ) && (int) $_GET['trashed'] ) {
				// translators: %d is the number of posts trashed.
				printf( esc_html( _n( '%d item moved to the trash.', '%d items moved to the trash.', (int) $_GET['trashed'], 'edit-flow' ) ), esc_html( number_format_i18n( (int) $_GET['trashed'] ) ) );

				// Only build an Undo link when there are numeric ids to restore.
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
				// translators: %d is the number of posts restored from the trash.
				printf( esc_html( _n( '%d item restored from the Trash.', '%d items restored from the Trash.', (int) $_GET['untrashed'], 'edit-flow' ) ), esc_html( number_format_i18n( (int) $_GET['untrashed'] ) ) );
				unset( $_GET['undeleted'] );
			}

			echo '</p></div>';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}

	/**
	 * Print the table navigation and filter controls, using the current user's filters if any are set.
	 */
	public function table_navigation() {
		$has_active_filter = ! empty( $this->user_filters['post_status'] )
			|| ! empty( $this->user_filters['cat'] )
			|| ! empty( $this->user_filters['author'] );
		?>
	<div class="tablenav" id="ef-story-budget-tablenav">
		<div class="alignleft actions">
			<?php $this->story_budget_time_range(); ?>

			<form method="GET" id="ef-story-budget-filters">
				<input type="hidden" name="page" value="story-budget"/>
				<?php wp_nonce_field( 'ef-story-budget-filter', 'ef-sb-filter-nonce', false ); ?>
				<?php
				foreach ( $this->story_budget_filters() as $select_id => $select_name ) {
					echo wp_kses_post( $this->story_budget_filter_options( $select_id, $select_name, $this->user_filters ) );
				}
				?>
				<input type="submit" id="post-query-submit" value="<?php esc_attr_e( 'Filter', 'edit-flow' ); ?>" class="button-primary button" />
				<?php if ( $has_active_filter ) : ?>
				<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'reset-filters', '1', menu_page_url( $this->module->slug, false ) ), 'ef-story-budget-reset-filters' ) ); ?>" id="post-query-clear" class="button-secondary button"><?php esc_html_e( 'Reset', 'edit-flow' ); ?></a>
				<?php endif; ?>
			</form>
		</div><!-- /alignleft actions -->
		<div class="clear"></div>

	</div><!-- /tablenav -->
		<?php
	}

	/**
	 * Update the current user's filters for story budget display with the filters in $_GET. The filters
	 * in $_GET take precedence over the current users filters if they exist.
	 */
	public function update_user_filters() {

		$current_user = wp_get_current_user();

		$user_filters = array(
			'post_status' => $this->filter_get_param( 'post_status' ),
			'cat'         => $this->filter_get_param( 'cat' ),
			'author'      => $this->filter_get_param( 'author' ),
			'start_date'  => $this->filter_get_param( 'start_date' ),
			'number_days' => $this->filter_get_param( 'number_days' ),
		);

		$current_user_filters = array();
		$current_user_filters = $this->get_user_meta( $current_user->ID, self::usermeta_key_prefix . 'filters', true );

		// If any of the $_GET vars are missing, then use the current user filter.
		foreach ( $user_filters as $key => $value ) {
			if ( is_null( $value ) && ! empty( $current_user_filters[ $key ] ) ) {
				$user_filters[ $key ] = $current_user_filters[ $key ];
			}
		}

		if ( ! $user_filters['start_date'] ) {
			$user_filters['start_date'] = date( 'Y-m-d' );
		}

		if ( ! $user_filters['number_days'] ) {
			$user_filters['number_days'] = 10;
		}

		/**
		 * Filters the current user's Story Budget filter values.
		 *
		 * The result sets the controls' selected values, forms the base of the query
		 * arguments for every term box, and is saved to the user's meta when the filter
		 * form was submitted with a valid nonce.
		 *
		 * @since 0.8
		 *
		 * @param array        $user_filters         Keys 'post_status', 'cat', 'author',
		 *                                           'start_date' and 'number_days'. Values
		 *                                           from the request take priority over
		 *                                           saved ones; unset filters are null.
		 * @param array|string $current_user_filters The filters saved in the user's meta,
		 *                                           or an empty string if none are saved.
		 */
		$user_filters = apply_filters( 'ef_story_budget_filter_values', $user_filters, $current_user_filters );

		// Only persist the filters when the filter form was submitted with a valid nonce; a
		// plain page load (or a crafted URL without the nonce) must not write to user meta.
		if ( $this->is_filter_form_submitted() ) {
			$this->update_user_meta( $current_user->ID, self::usermeta_key_prefix . 'filters', $user_filters );
		}
		return $user_filters;
	}

	/**
	 * Whether the current request is a Story Budget filter submission carrying a valid nonce.
	 *
	 * @return bool
	 */
	private function is_filter_form_submitted() {
		if ( ! isset( $_GET['ef-sb-filter-nonce'] ) ) {
			return false;
		}
		return (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ef-sb-filter-nonce'] ) ), 'ef-story-budget-filter' );
	}

	/**
	 * Get the filters for the current user for the story budget display, or insert the default
	 * filters if not already set.
	 *
	 * @return array The filters for the current user, or the default filters if the current user has none.
	 */
	public function get_user_filters() {

		$current_user = wp_get_current_user();
		$user_filters = array();
		$user_filters = $this->get_user_meta( $current_user->ID, self::usermeta_key_prefix . 'filters', true );

		// If usermeta didn't have filters already, insert defaults into DB.
		if ( empty( $user_filters ) ) {
			$user_filters = $this->update_user_filters();
		}
		return $user_filters;
	}

	/**
	 * Get a sanitized parameter from the $_GET superglobal.
	 *
	 * @param string $param The parameter to look for in $_GET.
	 * @return null|string Null if the parameter is not set, empty string if empty,
	 *                     or a sanitized version of the parameter if set and not empty.
	 */
	public function filter_get_param( $param ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filter retrieval.
		// Sure, this could be done in one line. But we're cooler than that: let's make it more readable!
		if ( ! isset( $_GET[ $param ] ) ) {
			return null;
		} elseif ( empty( $_GET[ $param ] ) ) {
			return '';
		}

		return sanitize_key( $_GET[ $param ] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Get the available filter names for the story budget.
	 *
	 * @return array The filter names.
	 */
	public function story_budget_filters() {
		$select_filter_names = array();

		$select_filter_names['post_status'] = 'post_status';
		$select_filter_names['cat']         = 'cat';
		$select_filter_names['author']      = 'author';

		/**
		 * Filters which controls appear in the Story Budget filter bar, in order.
		 *
		 * Edit Flow prints its own controls for 'post_status', 'cat' and 'author'. For
		 * any other ID it fires {@see 'ef_story_budget_filter_display'}.
		 *
		 * @since 0.8
		 *
		 * @param array $select_filter_names Filter ID => filter name. Default 'post_status',
		 *                                   'cat' and 'author', each mapped to itself.
		 */
		return apply_filters( 'ef_story_budget_filter_names', $select_filter_names );
	}

	/**
	 * Output the filter options for the story budget.
	 *
	 * @param string $select_id   The ID of the select element.
	 * @param string $select_name The name of the select element.
	 * @param array  $filters     The current filter values.
	 */
	public function story_budget_filter_options( $select_id, $select_name, $filters ) {
		switch ( $select_id ) {
			case 'post_status':
				$post_stati = $this->get_budget_post_stati();
				?>
				<label for="post_status">
					<span class="screen-reader-text"><?php esc_html_e( 'Filter by status', 'edit-flow' ); ?></span>
					<select id="post_status" name="post_status">
						<option value=""><?php esc_html_e( 'View all statuses', 'edit-flow' ); ?></option>
						<?php
						foreach ( $post_stati as $status ) {
							echo '<option value="' . esc_attr( $status->name ) . '" ' . selected( $status->name, $filters['post_status'], false ) . '>' . esc_html( $status->label ) . '</option>';
						}
						echo '<option value="unpublish"' . selected( 'unpublish', $filters['post_status'], false ) . '>' . esc_html__( 'Unpublished', 'edit-flow' ) . '</option>';
						?>
					</select>
				</label>
				<?php
				break;
			case 'cat':
				if ( taxonomy_exists( $this->taxonomy_used ) ) {
					$taxonomy_obj = get_taxonomy( $this->taxonomy_used );
					echo '<label for="cat">';
					// translators: %s is the taxonomy name (e.g., "category", "tag").
					echo '<span class="screen-reader-text">' . esc_html( sprintf( __( 'Filter by %s', 'edit-flow' ), $taxonomy_obj->labels->singular_name ) ) . '</span>';
					$dropdown_args = array(
						// translators: %s is the taxonomy name (e.g., "categories", "tags").
						'show_option_all' => sprintf( __( 'View all %s', 'edit-flow' ), strtolower( $taxonomy_obj->labels->name ) ),
						'hide_empty'      => 0,
						'hierarchical'    => $taxonomy_obj->hierarchical,
						'show_count'      => 0,
						'orderby'         => 'name',
						'selected'        => $this->user_filters['cat'],
						'taxonomy'        => $this->taxonomy_used,
					);
					wp_dropdown_categories( $dropdown_args );
					echo '</label>';
				}
				break;
			case 'author':
				echo '<label for="author">';
				echo '<span class="screen-reader-text">' . esc_html__( 'Filter by author', 'edit-flow' ) . '</span>';
				$users_dropdown_args = array(
					'show_option_all' => __( 'View all users', 'edit-flow' ),
					'name'            => 'author',
					'selected'        => $this->user_filters['author'],
					'who'             => 'authors',
				);
				/**
				 * Filters the arguments for the author dropdown in the Story Budget filter bar.
				 *
				 * Keep 'name' as 'author', because Edit Flow reads the author filter from
				 * that query argument.
				 *
				 * @since 0.7.1
				 *
				 * @param array $users_dropdown_args Arguments for wp_dropdown_users().
				 */
				$users_dropdown_args = apply_filters( 'ef_story_budget_users_dropdown_args', $users_dropdown_args );
				wp_dropdown_users( $users_dropdown_args );
				echo '</label>';
				break;
			default:
				/**
				 * Fires inside the Story Budget filter form for each filter Edit Flow doesn't print itself.
				 *
				 * Echo the control here. The form is submitted with GET, so the control's
				 * `name` becomes a query argument.
				 *
				 * @since 0.8
				 *
				 * @param string $select_id   The filter ID (array key from {@see 'ef_story_budget_filter_names'}).
				 * @param string $select_name The filter name (array value from {@see 'ef_story_budget_filter_names'}).
				 * @param array  $filters     The current user's filter values.
				 */
				do_action( 'ef_story_budget_filter_display', $select_id, $select_name, $filters );
				break;
		}
	}

	/**
	 * Returns a list of custom status objects used by the story budget
	 *
	 * @return array An array of StdClass objects representing statuses
	 */
	public function get_budget_post_stati() {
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
		 * Filters the post statuses the Story Budget knows about.
		 *
		 * They fill the status dropdown and make up the Unpublished option, which
		 * queries every status in the list except 'publish', and except 'future'
		 * unless {@see 'ef_show_scheduled_as_unpublished'} returns true.
		 *
		 * @since 0.9.5
		 *
		 * @param object[] $final_statuses Registered post status objects, as from
		 *                                 get_post_stati(), in registration order.
		 */
		return apply_filters( 'ef_budget_post_stati', $final_statuses );
	}
}
