<?php
/**
 * Dashboard Notepad Widget for Edit Flow.
 *
 * @package EditFlow
 */

/**
 * A notepad for the dashboard.
 */
class EF_Dashboard_Notepad_Widget {

	// phpcs:ignore Generic.NamingConventions.UpperCaseConstantName.ClassConstantNotUpperCase
	const notepad_post_type = 'dashboard-note';

	/**
	 * Capability required to edit the notepad.
	 *
	 * @var string
	 */
	public $edit_cap = 'edit_others_posts';

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Silence is golden.
	}

	/**
	 * Initialize the widget.
	 *
	 * @return void
	 */
	public function init() {

		/**
		 * Filters the capability needed to write the shared dashboard notepad.
		 *
		 * Users who can see dashboard widgets but lack this capability see the note
		 * read-only. Filtered before registration, because the post type's
		 * capabilities are built from it.
		 *
		 * @since 0.8
		 * @since 0.11.2 Every capability of the `dashboard-note` post type resolves to
		 *               the returned value, and the widget shows only notes whose
		 *               author holds it.
		 *
		 * @param string $edit_cap Capability name. Default 'edit_others_posts'.
		 */
		$this->edit_cap = apply_filters( 'ef_dashboard_notepad_edit_cap', $this->edit_cap );

		register_post_type( self::notepad_post_type, array(
			'rewrite'         => false,
			'label'           => __( 'Dashboard Note', 'edit-flow' ),
			'capability_type' => 'dashboard_note',
			'map_meta_cap'    => true,
			'capabilities'    => array_fill_keys(
				array(
					'create_posts',
					'edit_posts',
					'edit_others_posts',
					'edit_private_posts',
					'edit_published_posts',
					'publish_posts',
					'read_private_posts',
					'delete_posts',
					'delete_others_posts',
					'delete_private_posts',
					'delete_published_posts',
				),
				$this->edit_cap
			),
		));

		add_action( 'admin_init', array( $this, 'handle_notepad_update' ) );
	}

	/**
	 * Handle a dashboard note being created or updated
	 *
	 * @since 0.8
	 */
	public function handle_notepad_update() {
		global $pagenow;

		if ( 'index.php' !== $pagenow || empty( $_POST['action'] ) || 'dashboard-notepad' !== $_POST['action'] ) {
			return;
		}

		check_admin_referer( 'dashboard-notepad' );

		if ( ! current_user_can( $this->edit_cap ) ) {
			wp_die( esc_html( EditFlow()->dashboard->messages['invalid-permissions'] ) );
		}

		$note_data = array(
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_filter_nohtml_kses is a valid sanitization function.
			'post_content' => isset( $_POST['note'] ) ? wp_filter_nohtml_kses( wp_unslash( $_POST['note'] ) ) : '',
			'post_type'    => self::notepad_post_type,
			'post_status'  => 'draft',
			'post_author'  => get_current_user_id(),
		);

		$existing_notepad = isset( $_POST['notepad-id'] ) ? get_post( absint( $_POST['notepad-id'] ) ) : null;
		if ( isset( $existing_notepad->post_type ) && self::notepad_post_type === $existing_notepad->post_type ) {
			$note_data['ID'] = $existing_notepad->ID;
		}

		wp_insert_post( $note_data );
	}

	/**
	 * Get the newest note whose author can edit the notepad.
	 *
	 * Notes by authors who no longer exist, or who don't hold the capability, are skipped but not deleted.
	 *
	 * @return WP_Post|null The note, or null if there isn't one to show.
	 */
	private function get_current_note() {
		// There is normally a single note, updated in place, so one bounded query is enough.
		$notes = get_posts( array(
			'posts_per_page' => 100,
			'post_status'    => 'draft',
			'post_type'      => self::notepad_post_type,
		) );

		foreach ( $notes as $note ) {
			if ( user_can( (int) $note->post_author, $this->edit_cap ) ) {
				return $note;
			}
		}

		return null;
	}

	/**
	 * Notepad Widget
	 * Editors can leave notes in the dashboard for authors and contributors
	 *
	 * @since 0.8
	 */
	public function notepad_widget() {

		$current_post = $this->get_current_note();
		$current_note = $current_post ? $current_post->post_content : '';
		$current_id   = $current_post ? $current_post->ID : 0;

		if ( $current_post ) {
			// translators: %1$s is the author name, %2$s is the date the note was last updated.
			$last_updated = '<span id="dashboard-notepad-last-updated">' . sprintf( __( '%1$s last updated on %2$s', 'edit-flow' ), get_user_by( 'id', $current_post->post_author )->display_name, get_the_modified_time( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $current_post ) ) . '</span>';
		} else {
			$last_updated = '';
		}

		if ( current_user_can( $this->edit_cap ) ) {
			echo '<form method="post" id="dashboard-notepad">';
			echo '<input type="hidden" name="action" value="dashboard-notepad" />';
			echo '<input type="hidden" name="notepad-id" value="' . esc_attr( $current_id ) . '" />';
			echo '<textarea style="width:100%" rows="10" name="note">';
			echo esc_textarea( trim( $current_note ) );
			echo '</textarea>';
			echo '<p class="submit">';
			echo wp_kses_post( $last_updated );
			echo '<span id="dashboard-notepad-submit-buttons">';
			submit_button( __( 'Update Note', 'edit-flow' ), 'primary', 'update-note', false );
			echo '</span>';
			echo '<div style="clear:both;"></div>';
			wp_nonce_field( 'dashboard-notepad' );
			echo '</form>';
		} else {
			echo '<form id="dashboard-notepad">';
			echo '<textarea style="width:100%" rows="10" name="note" disabled="disabled">';
			echo esc_textarea( trim( $current_note ) );
			echo '</textarea>';
			echo wp_kses_post( $last_updated );
			echo '</form>';
		}
	}
}
