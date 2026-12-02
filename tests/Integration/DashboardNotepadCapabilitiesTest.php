<?php
/**
 * Dashboard Notepad capability integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

class DashboardNotepadCapabilitiesTest extends TestCase {

	/**
	 * Post type capabilities that map to the notepad capability.
	 */
	private const MAPPED_CAPS = array(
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
	);

	/**
	 * User IDs, keyed by role.
	 *
	 * @var int[]
	 */
	private static $users = array();

	public static function wpSetUpBeforeClass( $factory ) {
		foreach ( array( 'editor', 'author', 'contributor' ) as $role ) {
			self::$users[ $role ] = $factory->user->create( array(
				'role'       => $role,
				'user_login' => "notepad_{$role}",
				'user_pass'  => 'password',
			) );
		}
	}

	public static function wpTearDownAfterClass() {
		foreach ( self::$users as $user_id ) {
			self::delete_user( $user_id );
		}
	}

	/**
	 * The $pagenow global before each test.
	 *
	 * @var string|null
	 */
	private $original_pagenow;

	public function set_up() {
		parent::set_up();

		$this->original_pagenow = $GLOBALS['pagenow'] ?? null;

		$this->widget()->edit_cap = 'edit_others_posts';
		$this->widget()->init();
	}

	public function tear_down() {
		$GLOBALS['pagenow'] = $this->original_pagenow;
		$_POST              = array();
		$_REQUEST           = array();

		remove_all_filters( 'ef_dashboard_notepad_edit_cap' );
		$this->widget()->edit_cap = 'edit_others_posts';
		$this->widget()->init();

		parent::tear_down();
	}

	/**
	 * Every capability core derives for the type resolves to the notepad capability.
	 */
	public function test_post_type_capabilities_resolve_to_the_default_cap() {
		$this->assert_mapped_caps( 'edit_others_posts' );
	}

	/**
	 * The filter decides the capability before the post type is registered.
	 */
	public function test_post_type_capabilities_resolve_to_the_filtered_cap() {
		add_filter( 'ef_dashboard_notepad_edit_cap', array( $this, 'return_publish_posts' ) );
		$this->widget()->init();

		$this->assertSame( 'publish_posts', $this->widget()->edit_cap );
		$this->assert_mapped_caps( 'publish_posts' );

		$this->assertTrue( user_can( self::$users['author'], get_post_type_object( 'dashboard-note' )->cap->create_posts ) );
		$this->assertFalse( user_can( self::$users['contributor'], get_post_type_object( 'dashboard-note' )->cap->create_posts ) );
	}

	/**
	 * Meta capabilities follow the notepad capability, for a user's own note as well as others'.
	 *
	 * @dataProvider data_statuses
	 *
	 * @param string $status Post status.
	 */
	public function test_meta_capabilities_follow_the_notepad_cap( $status ) {
		foreach ( self::$users as $role => $user_id ) {
			$expected = 'editor' === $role;

			foreach ( array( $user_id, self::$users['editor'] ) as $author_id ) {
				$note_id = $this->create_note( $author_id, 'Note', '2026-01-01 10:00:00', $status );

				$this->assertSame( $expected, user_can( $user_id, 'edit_post', $note_id ), "{$role} edit_post" );
				$this->assertSame( $expected, user_can( $user_id, 'delete_post', $note_id ), "{$role} delete_post" );
				$this->assertSame( $expected, user_can( $user_id, 'publish_post', $note_id ), "{$role} publish_post" );
			}
		}
	}

	public function data_statuses() {
		return array(
			'draft'   => array( 'draft' ),
			'private' => array( 'private' ),
			'publish' => array( 'publish' ),
		);
	}

	/**
	 * Creating a note over XML-RPC needs the notepad capability.
	 */
	public function test_xml_rpc_note_creation_requires_the_notepad_cap() {
		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

		add_filter( 'xmlrpc_enabled', '__return_true' );

		$content = array(
			'post_type'    => 'dashboard-note',
			'post_status'  => 'draft',
			'post_content' => 'Note',
		);

		$server = new \wp_xmlrpc_server();
		$result = $server->wp_newPost( array( 1, 'notepad_contributor', 'password', $content ) );
		$this->assertInstanceOf( \IXR_Error::class, $result );
		$this->assertSame( 401, $result->code );

		$server = new \wp_xmlrpc_server();
		$result = $server->wp_newPost( array( 1, 'notepad_editor', 'password', $content ) );
		$this->assertIsNumeric( $result );
	}

	/**
	 * An existing note by a user with the capability still shows, to everyone.
	 *
	 * @dataProvider data_roles
	 *
	 * @param string $role Role of the user viewing the dashboard.
	 */
	public function test_existing_note_is_shown( $role ) {
		$this->create_note( self::$users['editor'], 'Team note' );

		$this->assertStringContainsString( 'Team note', $this->render_as( self::$users[ $role ] ) );
	}

	public function data_roles() {
		return array(
			'editor'      => array( 'editor' ),
			'contributor' => array( 'contributor' ),
		);
	}

	/**
	 * A newer note by a user without the capability doesn't take the place of the team's note.
	 */
	public function test_newest_note_by_a_user_with_the_cap_is_shown() {
		$team_note_id = $this->create_note( self::$users['editor'], 'Team note', '2026-01-01 10:00:00' );
		$this->create_note( self::$users['contributor'], 'Other note', '2026-01-02 10:00:00' );

		$output = $this->render_as( self::$users['editor'] );

		$this->assertStringContainsString( 'Team note', $output );
		$this->assertStringNotContainsString( 'Other note', $output );
		$this->assertStringContainsString( 'name="notepad-id" value="' . $team_note_id . '"', $output );
	}

	/**
	 * With no note to show, the notepad is empty and has no last updated line.
	 */
	public function test_notepad_is_empty_when_no_author_has_the_cap() {
		$this->create_note( self::$users['contributor'], 'Other note' );

		$output = $this->render_as( self::$users['editor'] );

		$this->assertStringNotContainsString( 'Other note', $output );
		$this->assertStringNotContainsString( 'dashboard-notepad-last-updated', $output );
		$this->assertStringContainsString( 'name="notepad-id" value="0"', $output );
	}

	/**
	 * The author's capability is checked against the filtered capability.
	 */
	public function test_filtered_cap_decides_which_note_is_shown() {
		$this->create_note( self::$users['author'], 'Author note' );
		$this->assertStringNotContainsString( 'Author note', $this->render_as( self::$users['contributor'] ) );

		add_filter( 'ef_dashboard_notepad_edit_cap', array( $this, 'return_publish_posts' ) );
		$this->widget()->init();

		$this->assertStringContainsString( 'Author note', $this->render_as( self::$users['contributor'] ) );
	}

	/**
	 * A note whose author no longer has the capability is kept, but not shown.
	 */
	public function test_note_by_a_demoted_author_is_kept_but_not_shown() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$note_id = $this->create_note( $user_id, 'Former editor note' );
		$this->assertStringContainsString( 'Former editor note', $this->render_as( self::$users['contributor'] ) );

		get_user_by( 'id', $user_id )->set_role( 'contributor' );

		$this->assertStringNotContainsString( 'Former editor note', $this->render_as( self::$users['contributor'] ) );
		$this->assertSame( 'Former editor note', get_post( $note_id )->post_content );
	}

	/**
	 * A note whose author has been deleted is kept, but not shown.
	 */
	public function test_note_by_a_deleted_author_is_kept_but_not_shown() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$note_id = $this->create_note( $user_id, 'Deleted editor note' );

		wp_delete_user( $user_id );

		$this->assertStringNotContainsString( 'Deleted editor note', $this->render_as( self::$users['editor'] ) );
		$this->assertSame( 'Deleted editor note', get_post( $note_id )->post_content );
	}

	/**
	 * A note reassigned to a user with the capability when its author is deleted is still shown.
	 */
	public function test_note_reassigned_on_deletion_is_shown() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->create_note( $user_id, 'Reassigned note' );

		wp_delete_user( $user_id, self::$users['editor'] );

		$this->assertStringContainsString( 'Reassigned note', $this->render_as( self::$users['contributor'] ) );
	}

	/**
	 * The dashboard form creates a note, then updates it in place.
	 */
	public function test_dashboard_form_saves_and_shows_the_note() {
		$this->save_note_as( self::$users['editor'], 'First version' );
		$this->assertStringContainsString( 'First version', $this->render_as( self::$users['contributor'] ) );

		$notes = $this->get_notes();
		$this->assertCount( 1, $notes );

		$this->save_note_as( self::$users['editor'], 'Second version', $notes[0]->ID );
		$this->assertStringContainsString( 'Second version', $this->render_as( self::$users['contributor'] ) );
		$this->assertCount( 1, $this->get_notes() );
	}

	/**
	 * Saving takes over an existing note, so it stays shown whoever wrote it first.
	 */
	public function test_dashboard_form_updates_a_note_by_another_user_with_the_cap() {
		$other_editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$note_id      = $this->create_note( $other_editor, 'Team note' );

		$this->save_note_as( self::$users['editor'], 'Updated note', $note_id );

		$this->assertSame( self::$users['editor'], (int) get_post( $note_id )->post_author );
		$this->assertStringContainsString( 'Updated note', $this->render_as( self::$users['contributor'] ) );
	}

	public function return_publish_posts() {
		return 'publish_posts';
	}

	private function widget() {
		global $edit_flow;

		return $edit_flow->dashboard->widgets->notepad_widget;
	}

	private function assert_mapped_caps( $expected ) {
		$post_type = get_post_type_object( 'dashboard-note' );

		$this->assertTrue( $post_type->map_meta_cap );

		foreach ( self::MAPPED_CAPS as $cap ) {
			$this->assertSame( $expected, $post_type->cap->$cap, $cap );
		}

		// Nothing core derives is left out, apart from the basic read cap and the meta capabilities.
		$this->assertEqualSets(
			array_merge( self::MAPPED_CAPS, array( 'read', 'edit_post', 'read_post', 'delete_post' ) ),
			array_keys( get_object_vars( $post_type->cap ) )
		);
	}

	private function create_note( $author_id, $content, $date = '2026-01-01 10:00:00', $status = 'draft' ) {
		return self::factory()->post->create( array(
			'post_type'    => 'dashboard-note',
			'post_status'  => $status,
			'post_author'  => $author_id,
			'post_content' => $content,
			'post_date'    => $date,
		) );
	}

	private function get_notes() {
		return get_posts( array(
			'post_type'   => 'dashboard-note',
			'post_status' => 'draft',
			'numberposts' => 10,
		) );
	}

	private function save_note_as( $user_id, $content, $note_id = 0 ) {
		global $pagenow;

		wp_set_current_user( $user_id );

		$pagenow              = 'index.php';
		$_POST                = array(
			'action'     => 'dashboard-notepad',
			'note'       => $content,
			'notepad-id' => (string) $note_id,
		);
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'dashboard-notepad' );

		$this->widget()->handle_notepad_update();
	}

	private function render_as( $user_id ) {
		wp_set_current_user( $user_id );

		ob_start();
		$this->widget()->notepad_widget();

		return ob_get_clean();
	}
}
