<?php
/**
 * Capabilities of the taxonomy that stores user groups.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use IXR_Error;
use wp_xmlrpc_server;
use Yoast\WPTestUtils\WPIntegration\TestCase;

class UserGroupsTaxonomyCapabilitiesTest extends TestCase {

	/**
	 * Capability in use before each test.
	 *
	 * @var string
	 */
	private $original_cap;

	/**
	 * A user group.
	 *
	 * @var object
	 */
	private $usergroup;

	protected function setUp(): void {
		parent::setUp();

		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

		global $edit_flow;
		$edit_flow->user_groups->install();
		$edit_flow->notifications->install();
		$this->original_cap = $edit_flow->user_groups->manage_usergroups_cap;
		$this->usergroup    = $edit_flow->user_groups->add_usergroup( array( 'name' => 'Fact Checkers' ), array( 1 ) );

		add_filter( 'xmlrpc_enabled', '__return_true' );
	}

	protected function tearDown(): void {
		global $edit_flow;
		remove_all_filters( 'ef_manage_usergroups_cap' );
		$edit_flow->user_groups->manage_usergroups_cap = $this->original_cap;
		$edit_flow->user_groups->register_usergroup_objects();
		$_POST = array();
		$_GET  = array();

		parent::tearDown();
	}

	/**
	 * The capability to manage user groups applies to all term capabilities.
	 */
	public function test_taxonomy_capabilities(): void {
		$this->assertEquals(
			(object) array(
				'manage_terms' => 'edit_usergroups',
				'edit_terms'   => 'edit_usergroups',
				'delete_terms' => 'edit_usergroups',
				'assign_terms' => 'edit_usergroups',
			),
			get_taxonomy( 'ef_usergroup' )->cap
		);
	}

	/**
	 * The filtered capability is the one the taxonomy is registered with.
	 */
	public function test_taxonomy_uses_filtered_capability(): void {
		global $edit_flow;

		add_filter(
			'ef_manage_usergroups_cap',
			static function () {
				return 'manage_options';
			}
		);
		$edit_flow->user_groups->init();

		$this->assertEquals(
			(object) array(
				'manage_terms' => 'manage_options',
				'edit_terms'   => 'manage_options',
				'delete_terms' => 'manage_options',
				'assign_terms' => 'manage_options',
			),
			get_taxonomy( 'ef_usergroup' )->cap
		);
	}

	/**
	 * Managing groups over XML-RPC needs the capability to manage user groups.
	 *
	 * @dataProvider data_manage_roles
	 *
	 * @param string $role    Role of the user making the request.
	 * @param bool   $allowed Whether the requests should be accepted.
	 */
	public function test_xmlrpc_requires_manage_usergroups( string $role, bool $allowed ): void {
		$login   = $this->create_user( $role )->user_login;
		$server  = new wp_xmlrpc_server();
		$term_id = $this->usergroup->term_id;

		$new    = $server->wp_newTerm( array(
			1,
			$login,
			'password',
			array(
				'taxonomy' => 'ef_usergroup',
				'name'     => 'Designers',
			),
		) );
		$edit   = $server->wp_editTerm( array(
			1,
			$login,
			'password',
			$term_id,
			array(
				'taxonomy' => 'ef_usergroup',
				'name'     => 'Checkers',
			),
		) );
		$name   = get_term( $term_id, 'ef_usergroup' )->name;
		$delete = $server->wp_deleteTerm( array( 1, $login, 'password', 'ef_usergroup', $term_id ) );

		foreach ( array( $new, $edit, $delete ) as $result ) {
			$this->assertSame( $allowed, ! $result instanceof IXR_Error );
		}
		$this->assertSame( $allowed, (bool) term_exists( 'Designers', 'ef_usergroup' ) );
		$this->assertSame( $allowed ? 'Checkers' : 'Fact Checkers', $name );
		$this->assertSame( $allowed, ! term_exists( $term_id, 'ef_usergroup' ) );
	}

	/**
	 * Data provider for managing groups.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function data_manage_roles(): array {
		return array(
			'editor'        => array( 'editor', false ),
			'administrator' => array( 'administrator', true ),
		);
	}

	/**
	 * Listing groups over XML-RPC needs the capability to manage user groups.
	 *
	 * @dataProvider data_assign_roles
	 *
	 * @param string $role              Role of the user making the request.
	 * @param bool   $can_subscribe     Whether the role can edit subscriptions.
	 * @param bool   $can_manage_groups Whether the role can manage user groups.
	 */
	public function test_xmlrpc_list_requires_manage_usergroups( string $role, bool $can_subscribe, bool $can_manage_groups ): void {
		$user   = $this->create_user( $role );
		$server = new wp_xmlrpc_server();

		$result = $server->wp_getTerms( array( 1, $user->user_login, 'password', 'ef_usergroup' ) );

		$this->assertSame( $can_subscribe, user_can( $user, 'edit_post_subscriptions' ) );
		$this->assertSame( $can_manage_groups, is_array( $result ) );
	}

	/**
	 * Saving a post only creates and assigns groups for users who can manage user groups.
	 *
	 * @dataProvider data_assign_roles
	 *
	 * @param string $role              Role of the user saving the post.
	 * @param bool   $can_subscribe     Whether the role can edit subscriptions.
	 * @param bool   $can_manage_groups Whether the role can manage user groups.
	 */
	public function test_tax_input_requires_manage_usergroups( string $role, bool $can_subscribe, bool $can_manage_groups ): void {
		$user = $this->create_user( $role );
		wp_set_current_user( $user->ID );
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $user->ID,
			)
		);

		wp_update_post(
			array(
				'ID'        => $post_id,
				'tax_input' => array( 'ef_usergroup' => array( $this->usergroup->term_id, 'Designers' ) ),
			)
		);

		$this->assertSame( $can_subscribe, user_can( $user, 'edit_post_subscriptions' ) );
		$this->assertSame( $can_manage_groups, (bool) term_exists( 'Designers', 'ef_usergroup' ) );
		$this->assertEqualsCanonicalizing(
			$can_manage_groups ? array( 'Designers', 'Fact Checkers' ) : array(),
			wp_get_object_terms( $post_id, 'ef_usergroup', array( 'fields' => 'names' ) )
		);
	}

	/**
	 * Data provider for assigning and listing groups.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function data_assign_roles(): array {
		return array(
			'contributor'   => array( 'contributor', false, false ),
			'author'        => array( 'author', true, false ),
			'editor'        => array( 'editor', true, false ),
			'administrator' => array( 'administrator', true, true ),
		);
	}

	/**
	 * The classic editor's notifications meta box saves groups for users who can edit subscriptions.
	 */
	public function test_meta_box_saves_groups_for_author(): void {
		global $edit_flow;

		$user = $this->create_user( 'author' );
		wp_set_current_user( $user->ID );
		$post = self::factory()->post->create_and_get(
			array(
				'post_status' => 'draft',
				'post_author' => $user->ID,
			)
		);
		set_current_screen( 'post' );
		$GLOBALS['post'] = $post;

		$_POST['ef_notifications_nonce'] = wp_create_nonce( 'save_user_usergroups' );
		$_POST['ef-save_followers']      = '1';
		$_POST['following_usergroups']   = array( $this->usergroup->term_id );
		$edit_flow->notifications->save_post_subscriptions( 'draft', 'draft', $post );

		$this->assertSame( array( $this->usergroup->term_id ), $edit_flow->notifications->get_following_usergroups( $post->ID, 'ids' ) );
	}

	/**
	 * The User Groups screen adds, edits and deletes groups.
	 */
	public function test_user_groups_screen_manages_groups(): void {
		global $edit_flow;

		wp_set_current_user( $this->create_user( 'administrator' )->ID );
		$_GET['page'] = $edit_flow->user_groups->module->settings_slug;

		$_POST = array(
			'submit'      => '1',
			'form-action' => 'add-usergroup',
			'_wpnonce'    => wp_create_nonce( 'add-usergroup' ),
			'name'        => 'Designers',
		);
		$this->run_until_redirect( 'handle_add_usergroup' );
		$usergroup = $edit_flow->user_groups->get_usergroup_by( 'name', 'Designers' );
		$this->assertIsObject( $usergroup );

		$_POST = array(
			'submit'          => '1',
			'form-action'     => 'edit-usergroup',
			'_wpnonce'        => wp_create_nonce( 'edit-usergroup' ),
			'usergroup_id'    => $usergroup->term_id,
			'name'            => 'Illustrators',
			'usergroup_users' => array( 1 ),
		);
		$this->run_until_redirect( 'handle_edit_usergroup' );
		$updated = $edit_flow->user_groups->get_usergroup_by( 'id', $usergroup->term_id );
		$this->assertSame( 'Illustrators', $updated->name );
		$this->assertSame( array( 1 ), $updated->user_ids );

		$_POST                = array();
		$_GET['action']       = 'delete-usergroup';
		$_GET['usergroup-id'] = $usergroup->term_id;
		$_GET['nonce']        = wp_create_nonce( 'delete-usergroup' );
		$this->run_until_redirect( 'handle_delete_usergroup' );
		$this->assertFalse( $edit_flow->user_groups->get_usergroup_by( 'id', $usergroup->term_id ) );
	}

	/**
	 * Run a screen handler, stopping where it would redirect and exit.
	 *
	 * @param string $handler Method name.
	 */
	private function run_until_redirect( string $handler ): void {
		global $edit_flow;

		$redirect = static function (): void {
			throw new \RuntimeException( 'redirect' );
		};
		add_filter( 'wp_redirect', $redirect );
		try {
			$edit_flow->user_groups->$handler();
			$this->fail( 'The handler did not redirect.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'redirect', $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $redirect );
		}
	}

	/**
	 * Create a user with a known password.
	 *
	 * @param string $role Role.
	 * @return \WP_User
	 */
	private function create_user( string $role ): \WP_User {
		return self::factory()->user->create_and_get(
			array(
				'role'      => $role,
				'user_pass' => 'password',
			)
		);
	}
}
