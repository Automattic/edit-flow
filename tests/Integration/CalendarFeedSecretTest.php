<?php
/**
 * Calendar feed secret lifecycle integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * @covers EF_Calendar
 */
class CalendarFeedSecretTest extends TestCase {

	const SECRET_META_KEY = 'ef_calendar_ics_secret';
	const SECRET          = 'original-secret-aaaaaaaaaaaaaaaa';

	protected function setUp(): void {
		parent::setUp();

		global $edit_flow;
		$edit_flow->calendar->install();

		// Passwords can change while nobody is logged in.
		wp_set_current_user( 0 );
		$edit_flow->calendar->init();
	}

	protected function tearDown(): void {
		unset( $_GET['action'], $_GET['_wpnonce'], $_GET['message'], $_SERVER['HTTP_REFERER'] );
		// Changing a password emails the user.
		reset_phpmailer_instance();

		parent::tearDown();
	}

	/**
	 * Resetting a password clears the secret.
	 */
	public function test_password_reset_clears_secret(): void {
		$user_id = $this->create_user_with_secret( 'editor' );

		reset_password( get_userdata( $user_id ), 'new-password' );

		$this->assertSame( '', $this->get_secret( $user_id ) );
	}

	/**
	 * The reset action alone clears the secret, as a site can replace wp_set_password().
	 */
	public function test_after_password_reset_action_clears_secret(): void {
		$user_id = $this->create_user_with_secret( 'editor' );

		do_action( 'after_password_reset', get_userdata( $user_id ), 'new-password' );

		$this->assertSame( '', $this->get_secret( $user_id ) );
	}

	/**
	 * Updating a user with a new password clears the secret.
	 */
	public function test_profile_update_with_new_password_clears_secret(): void {
		$user_id = $this->create_user_with_secret( 'editor' );

		wp_update_user(
			array(
				'ID'        => $user_id,
				'user_pass' => 'new-password',
			)
		);

		$this->assertSame( '', $this->get_secret( $user_id ) );
	}

	/**
	 * Updating a user over REST with a new password clears the secret.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_password_update_clears_secret(): void {
		$user_id = $this->create_user_with_secret( 'contributor' );
		wp_set_current_user( $user_id );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/users/me' );
		$request->set_param( 'password', 'new-password' );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '', $this->get_secret( $user_id ) );
	}

	/**
	 * Updating other profile fields keeps the secret.
	 */
	public function test_profile_update_without_password_keeps_secret(): void {
		$user_id = $this->create_user_with_secret( 'editor' );

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => 'New Name',
			)
		);

		$this->assertSame( self::SECRET, $this->get_secret( $user_id ) );
	}

	/**
	 * Setting a new password directly clears the secret.
	 */
	public function test_set_password_clears_secret(): void {
		$user_id = $this->create_user_with_secret( 'editor' );

		wp_set_password( 'new-password', $user_id );

		$this->assertSame( '', $this->get_secret( $user_id ) );
	}

	/**
	 * Rehashing an unchanged password, as WordPress does at login, keeps the secret.
	 */
	public function test_rehashing_unchanged_password_keeps_secret(): void {
		if ( version_compare( get_bloginfo( 'version' ), '6.7', '<' ) ) {
			$this->markTestSkipped( 'WordPress passes the previous user data from 6.7.' );
		}

		$user_id  = $this->create_user_with_secret( 'editor' );
		$old_hash = get_userdata( $user_id )->user_pass;

		wp_set_password( 'original-password', $user_id );

		$this->assertNotSame( $old_hash, get_userdata( $user_id )->user_pass );
		$this->assertSame( self::SECRET, $this->get_secret( $user_id ) );
	}

	/**
	 * A password change leaves other users' secrets, and users without a secret, alone.
	 */
	public function test_password_change_only_affects_that_user(): void {
		$user_id    = $this->create_user_with_secret( 'editor' );
		$other_id   = $this->create_user_with_secret( 'editor' );
		$without_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		wp_set_password( 'new-password', $user_id );
		wp_set_password( 'new-password', $without_id );

		$this->assertSame( self::SECRET, $this->get_secret( $other_id ) );
		$this->assertFalse( metadata_exists( 'user', $without_id, self::SECRET_META_KEY ) );
	}

	/**
	 * A cleared secret is replaced the next time the user views Screen Options.
	 */
	public function test_cleared_secret_is_replaced_in_screen_options(): void {
		$user_id = $this->create_user_with_secret( 'contributor' );
		wp_set_password( 'new-password', $user_id );
		wp_set_current_user( $user_id );

		$output = $this->calendar()->generate_screen_options();

		$secret = $this->get_secret( $user_id );
		$this->assertSame( 32, strlen( $secret ) );
		$this->assertStringContainsString( $secret, $output );
	}

	/**
	 * Any calendar user can regenerate their own secret with the Screen Options link.
	 */
	public function test_screen_options_link_regenerates_own_secret(): void {
		$user_id  = $this->create_user_with_secret( 'contributor' );
		$other_id = $this->create_user_with_secret( 'contributor' );
		wp_set_current_user( $user_id );

		$this->follow_link( $this->calendar()->generate_screen_options(), 'ef_calendar_regenerate_calendar_feed_secret' );
		$location = $this->get_redirect( 'handle_regenerate_calendar_feed_secret' );

		$this->assertSame( admin_url( 'index.php?page=calendar&message=key-regenerated' ), $location );
		$this->assertSame( 32, strlen( $this->get_secret( $user_id ) ) );
		$this->assertNotSame( self::SECRET, $this->get_secret( $user_id ) );
		$this->assertSame( self::SECRET, $this->get_secret( $other_id ) );
	}

	/**
	 * The user returns to the page on which they used the link.
	 */
	public function test_regenerate_returns_to_referring_page(): void {
		$referer = admin_url( 'admin.php?page=ef-calendar-settings' );
		wp_set_current_user( $this->create_user_with_secret( 'administrator' ) );
		$_SERVER['HTTP_REFERER'] = $referer;

		$this->follow_link( $this->get_settings_field(), 'ef_calendar_regenerate_calendar_feed_secret' );

		$this->assertSame(
			$referer . '&message=key-regenerated',
			$this->get_redirect( 'handle_regenerate_calendar_feed_secret' )
		);
	}

	/**
	 * Regenerating requires a valid nonce.
	 */
	public function test_regenerate_requires_nonce(): void {
		$user_id = $this->create_user_with_secret( 'contributor' );
		wp_set_current_user( $user_id );
		$_GET['action'] = 'ef_calendar_regenerate_calendar_feed_secret';

		$this->assert_dies( 'handle_regenerate_calendar_feed_secret' );

		$this->assertSame( self::SECRET, $this->get_secret( $user_id ) );
	}

	/**
	 * The calendar confirms that the secret was regenerated.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_calendar_confirms_regeneration(): void {
		wp_set_current_user( $this->create_user_with_secret( 'contributor' ) );
		$this->calendar()->init();
		$this->calendar()->module->options->post_types = array( 'post' => 'on' );
		$_GET['message']                               = 'key-regenerated';

		ob_start();
		$this->calendar()->view_calendar();
		$output = ob_get_clean();

		$this->assertStringContainsString( esc_html( $this->calendar()->module->messages['key-regenerated'] ), $output );
	}

	/**
	 * An administrator can regenerate the secrets of all users on the site.
	 */
	public function test_administrator_can_regenerate_all_secrets(): void {
		$admin_id       = $this->create_user_with_secret( 'administrator' );
		$editor_id      = $this->create_user_with_secret( 'editor' );
		$contributor_id = $this->create_user_with_secret( 'contributor' );
		wp_set_current_user( $admin_id );

		$this->follow_link( $this->get_settings_field(), 'ef_calendar_regenerate_all_calendar_feed_secrets' );
		$location = $this->get_redirect( 'handle_regenerate_all_calendar_feed_secrets' );

		$this->assertSame( admin_url( 'admin.php?page=ef-calendar-settings&message=keys-regenerated' ), $location );
		$this->assertSame( '', $this->get_secret( $admin_id ) );
		$this->assertSame( '', $this->get_secret( $editor_id ) );
		$this->assertSame( '', $this->get_secret( $contributor_id ) );
	}

	/**
	 * Regenerating all secrets requires the capability to manage options.
	 */
	public function test_regenerate_all_requires_capability(): void {
		$user_id = $this->create_user_with_secret( 'editor' );
		wp_set_current_user( $user_id );
		$_GET['action']   = 'ef_calendar_regenerate_all_calendar_feed_secrets';
		$_GET['_wpnonce'] = wp_create_nonce( 'ef-regenerate-all-ics-keys' );

		$this->assert_dies( 'handle_regenerate_all_calendar_feed_secrets' );

		$this->assertSame( self::SECRET, $this->get_secret( $user_id ) );
	}

	/**
	 * Regenerating all secrets requires its own nonce.
	 */
	public function test_regenerate_all_requires_its_own_nonce(): void {
		$user_id = $this->create_user_with_secret( 'administrator' );
		wp_set_current_user( $user_id );
		$_GET['action']   = 'ef_calendar_regenerate_all_calendar_feed_secrets';
		$_GET['_wpnonce'] = wp_create_nonce( 'ef-regenerate-ics-key' );

		$this->assert_dies( 'handle_regenerate_all_calendar_feed_secrets' );

		$this->assertSame( self::SECRET, $this->get_secret( $user_id ) );
	}

	/**
	 * Regenerating all secrets on one site leaves users of other sites alone.
	 */
	public function test_regenerate_all_is_limited_to_site_users(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Requires multisite.' );
		}

		$admin_id = $this->create_user_with_secret( 'administrator' );
		$other_id = $this->create_user_with_secret( 'editor' );
		remove_user_from_blog( $other_id, get_current_blog_id() );
		wp_set_current_user( $admin_id );

		$this->follow_link( $this->get_settings_field(), 'ef_calendar_regenerate_all_calendar_feed_secrets' );
		$this->get_redirect( 'handle_regenerate_all_calendar_feed_secrets' );

		$this->assertSame( '', $this->get_secret( $admin_id ) );
		$this->assertSame( self::SECRET, $this->get_secret( $other_id ) );
	}

	/**
	 * A password changed on one site clears the secret for every site.
	 */
	public function test_password_change_clears_secret_for_every_site(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Requires multisite.' );
		}

		$user_id = $this->create_user_with_secret( 'editor' );
		$blog_id = self::factory()->blog->create();

		switch_to_blog( $blog_id );
		wp_set_password( 'new-password', $user_id );
		restore_current_blog();

		$this->assertSame( '', $this->get_secret( $user_id ) );
	}

	/**
	 * Get the calendar module.
	 *
	 * @return \EF_Calendar
	 */
	private function calendar(): \EF_Calendar {
		global $edit_flow;

		return $edit_flow->calendar;
	}

	/**
	 * Create a user who already has a feed secret.
	 *
	 * @param string $role The user's role.
	 * @return int The user ID.
	 */
	private function create_user_with_secret( string $role ): int {
		$user_id = self::factory()->user->create(
			array(
				'role'      => $role,
				'user_pass' => 'original-password',
			)
		);
		update_user_meta( $user_id, self::SECRET_META_KEY, self::SECRET );

		return $user_id;
	}

	/**
	 * Get the secret stored for a user.
	 *
	 * @param int $user_id The user ID.
	 * @return string The stored secret.
	 */
	private function get_secret( int $user_id ): string {
		return (string) get_user_meta( $user_id, self::SECRET_META_KEY, true );
	}

	/**
	 * Get the markup of the subscription settings field.
	 *
	 * @return string The markup.
	 */
	private function get_settings_field(): string {
		ob_start();
		$this->calendar()->settings_ics_subscription_option();

		return (string) ob_get_clean();
	}

	/**
	 * Set up the request that a link in some markup makes.
	 *
	 * @param string $markup The markup containing the link.
	 * @param string $action The action the link requests.
	 */
	private function follow_link( string $markup, string $action ): void {
		$this->assertSame( 1, preg_match( '/href="([^"]*action=' . $action . '&[^"]*)"/', $markup, $matches ), 'The link should be present.' );

		wp_parse_str( (string) wp_parse_url( html_entity_decode( $matches[1] ), PHP_URL_QUERY ), $query );
		$_GET['action']   = $query['action'];
		$_GET['_wpnonce'] = $query['_wpnonce'];
	}

	/**
	 * Run a handler that ends in a redirect and return where it redirects to.
	 *
	 * @param string $handler The handler method.
	 * @return string The redirect location.
	 */
	private function get_redirect( string $handler ): string {
		// The handler exits after redirecting, so unwind it from the filter instead.
		// phpcs:ignore WordPressVIPMinimum.Hooks.AlwaysReturnInFilter.MissingReturnStatement, WordPressVIPMinimum.Hooks.AlwaysReturnInFilter.TerminatingInsteadOfReturn -- Intentionally throws to unwind the handler before its exit.
		$intercept = function ( $location ) {
			throw new \RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $intercept );

		try {
			$this->calendar()->$handler();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $intercept );
		}

		$this->fail( 'The handler should redirect.' );
	}

	/**
	 * Assert that a handler ends in wp_die().
	 *
	 * @param string $handler The handler method.
	 */
	private function assert_dies( string $handler ): void {
		$died = false;
		try {
			$this->calendar()->$handler();
		} catch ( \WPDieException $e ) {
			$died = true;
		}

		$this->assertTrue( $died, 'The handler should refuse the request.' );
	}
}
