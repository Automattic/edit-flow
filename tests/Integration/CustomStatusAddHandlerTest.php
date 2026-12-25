<?php
/**
 * Tests for the handle_add_custom_status admin form handler.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Test that handle_add_custom_status checks both nonce and capability.
 */
class CustomStatusAddHandlerTest extends TestCase {

	protected static $admin_user_id;

	/**
	 * Custom status module instance.
	 *
	 * @var \EF_Custom_Status
	 */
	protected $custom_status;

	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin_user_id = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	public static function wpTearDownAfterClass() {
		self::delete_user( self::$admin_user_id );
	}

	protected function setUp(): void {
		parent::setUp();

		global $edit_flow;
		$this->custom_status = $edit_flow->custom_status;
	}

	protected function tearDown(): void {
		unset( $_POST['submit'], $_POST['action'], $_POST['status_name'], $_POST['_wpnonce'] );
		unset( $_GET['page'] );

		parent::tearDown();
	}

	/**
	 * A user without manage_options must not be able to add a custom status,
	 * even with a valid nonce.
	 */
	public function test_handle_add_custom_status_requires_capability() {
		$subscriber_id = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );

		$_POST['submit']      = 'Add New Status';
		$_POST['action']      = 'add-new';
		$_GET['page']         = $this->custom_status->module->settings_slug;
		$_POST['status_name'] = 'Unauthorised Status';
		$_POST['_wpnonce']    = wp_create_nonce( 'custom-status-add-nonce' );

		$this->expectException( \WPDieException::class );
		$this->custom_status->handle_add_custom_status();
	}

	/**
	 * An administrator must be able to add a custom status end-to-end.
	 */
	public function test_handle_add_custom_status_succeeds_for_admin() {
		wp_set_current_user( self::$admin_user_id );

		// The handler's success path ends with wp_redirect(); exit. A bare exit
		// would terminate the whole PHPUnit process, so intercept wp_redirect and
		// throw: the exception unwinds the handler before it reaches exit, while
		// still proving the success path was taken and letting us assert the
		// status was created.
		$redirected = false;
		add_filter(
			'wp_redirect',
			// phpcs:ignore WordPressVIPMinimum.Hooks.AlwaysReturnInFilter.MissingReturnStatement, WordPressVIPMinimum.Hooks.AlwaysReturnInFilter.TerminatingInsteadOfReturn -- Intentionally throws to unwind the handler before its exit; it never returns.
			function ( $location ) use ( &$redirected ) {
				$redirected = true;
				throw new \RuntimeException( 'wp_redirect intercepted' );
			}
		);

		// The handler rejects names longer than 20 characters, so keep it short.
		$status_name = 'Sec ' . wp_generate_password( 6, false );

		$_POST['submit']      = 'Add New Status';
		$_POST['action']      = 'add-new';
		$_GET['page']         = $this->custom_status->module->settings_slug;
		$_POST['status_name'] = $status_name;
		$_POST['_wpnonce']    = wp_create_nonce( 'custom-status-add-nonce' );

		try {
			$this->custom_status->handle_add_custom_status();
			$this->fail( 'Handler should have redirected after a successful add.' );
		} catch ( \WPDieException $e ) {
			$this->fail( 'Admin should not hit wp_die on a valid add request: ' . $e->getMessage() );
		} catch ( \RuntimeException $e ) {
			// Expected: the success path reached wp_redirect().
			$this->assertSame( 'wp_redirect intercepted', $e->getMessage() );
		}

		$this->assertTrue( $redirected, 'Handler should redirect after adding the status.' );

		$status = $this->custom_status->get_custom_status_by( 'slug', sanitize_title( $status_name ) );
		$this->assertNotFalse( $status, 'Custom status should have been created.' );
	}

	/**
	 * A non-Latin name within the 20-character limit is accepted, and posts saved
	 * with the new status keep it.
	 */
	public function test_handle_add_custom_status_accepts_non_latin_name() {
		wp_set_current_user( self::$admin_user_id );
		add_filter(
			'wp_redirect',
			// phpcs:ignore WordPressVIPMinimum.Hooks.AlwaysReturnInFilter.MissingReturnStatement, WordPressVIPMinimum.Hooks.AlwaysReturnInFilter.TerminatingInsteadOfReturn -- Intentionally throws to unwind the handler before its exit; it never returns.
			function () {
				throw new \RuntimeException( 'wp_redirect intercepted' );
			}
		);

		// Eight characters, but 24 bytes, which strlen() rejected.
		$status_name = '進行中のレビュー';

		$_POST['submit']      = 'Add New Status';
		$_POST['action']      = 'add-new';
		$_GET['page']         = $this->custom_status->module->settings_slug;
		$_POST['status_name'] = $status_name;
		$_POST['_wpnonce']    = wp_create_nonce( 'custom-status-add-nonce' );

		try {
			$this->custom_status->handle_add_custom_status();
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'wp_redirect intercepted', $e->getMessage() );
		}
		$this->assertSame( array(), EditFlow()->settings->form_errors );

		$slug   = $this->custom_status->get_status_slug( $status_name );
		$status = $this->custom_status->get_custom_status_by( 'slug', $slug );
		$this->assertNotFalse( $status, 'Custom status should have been created.' );
		$this->assertSame( $status_name, $status->name );
		$this->assertLessThanOrEqual( 20, strlen( $status->slug ) );

		$this->custom_status->register_custom_statuses();
		$post_id = $this->factory()->post->create( array( 'post_status' => $status->slug ) );
		$this->assertSame( $status->slug, get_post_status( $post_id ), 'Posts should be saved under the status slug.' );
	}

	public function test_status_slug_is_a_valid_post_status_key() {
		$this->assertSame( 'in-progress', $this->custom_status->get_status_slug( 'In Progress' ) );
		$this->assertSame( 'e980b2e8a18ce4b8ad', $this->custom_status->get_status_slug( '進行中' ) );

		$slug = $this->custom_status->get_status_slug( '進行中のレビュー' );
		$this->assertSame( sanitize_key( $slug ), $slug );
		$this->assertSame( 20, strlen( $slug ) );
	}
}
