<?php
/**
 * Tests for the handle_edit_custom_status admin form handler.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * After a status is edited, the handler redirects to a message that exists.
 */
class CustomStatusEditHandlerTest extends TestCase {

	protected function tearDown(): void {
		unset( $_POST['submit'], $_POST['_wpnonce'], $_POST['name'], $_POST['description'], $_GET['page'], $_GET['action'], $_GET['term-id'] );
		parent::tearDown();
	}

	public function test_edit_redirects_to_the_status_updated_message(): void {
		global $edit_flow;

		$custom_status = $edit_flow->custom_status;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$created = $custom_status->add_custom_status( 'Ready for Legal' );
		$this->assertIsArray( $created );

		$location = '';
		add_filter(
			'wp_redirect',
			// phpcs:ignore WordPressVIPMinimum.Hooks.AlwaysReturnInFilter.MissingReturnStatement, WordPressVIPMinimum.Hooks.AlwaysReturnInFilter.TerminatingInsteadOfReturn -- Intentionally throws to unwind the handler before its exit; it never returns.
			function ( $url ) use ( &$location ) {
				$location = $url;
				throw new \RuntimeException( 'wp_redirect intercepted' );
			}
		);

		$_POST['submit']      = 'Update Status';
		$_POST['_wpnonce']    = wp_create_nonce( 'edit-status' );
		$_POST['name']        = 'Ready for Legal';
		$_POST['description'] = 'Waiting for the legal team.';
		$_GET['page']         = $custom_status->module->settings_slug;
		$_GET['action']       = 'edit-status';
		$_GET['term-id']      = (string) $created['term_id'];

		try {
			$custom_status->handle_edit_custom_status();
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'wp_redirect intercepted', $e->getMessage() );
		}

		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
		$this->assertArrayHasKey( 'message', $query );
		$this->assertArrayHasKey( $query['message'], $custom_status->module->messages, 'The redirect should name a message that exists.' );
	}
}
