<?php
/**
 * Tests for the "Posts I'm Following" dashboard widget.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * The widget shows when each followed post was last updated.
 */
class DashboardMyPostsWidgetTest extends TestCase {

	public function test_widget_shows_the_last_modified_date(): void {
		global $edit_flow, $wpdb;

		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );
		$post_id = self::factory()->post->create( array( 'post_date' => '2020-01-01 12:00:00' ) );
		$wpdb->update( $wpdb->posts, array( 'post_modified' => '2025-06-15 09:30:00' ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
		$edit_flow->notifications->follow_post_user( get_post( $post_id ), $user_id );

		ob_start();
		$edit_flow->dashboard->myposts_widget();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( mysql2date( get_option( 'date_format' ), '2025-06-15 09:30:00' ), $html );
		$this->assertStringNotContainsString( mysql2date( get_option( 'date_format' ), '2020-01-01 12:00:00' ), $html );
	}
}
