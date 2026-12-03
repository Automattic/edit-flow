<?php
/**
 * Changing a post's followers over AJAX.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use WPAjaxDieContinueException;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class NotificationsFollowersAjaxTest extends AjaxTestCase {

	protected function setUp(): void {
		parent::setUp();

		global $edit_flow;
		$edit_flow->notifications->install();
	}

	/**
	 * The notifications meta box sets the followers, and the follow link adds and removes the current user.
	 *
	 * @dataProvider data_subscription_roles
	 *
	 * @param string $role Role of the user making the requests.
	 */
	public function test_followers_are_updated( string $role ): void {
		global $edit_flow;

		$user  = self::factory()->user->create_and_get(
			array(
				'role'       => $role,
				'user_login' => 'following-user',
			)
		);
		$other = self::factory()->user->create_and_get(
			array(
				'role'       => 'editor',
				'user_login' => 'following-editor',
			)
		);
		wp_set_current_user( $user->ID );
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $user->ID,
			)
		);

		$_POST['_nonce']                = wp_create_nonce( 'save_user_usergroups' );
		$_POST['post_id']               = $post_id;
		$_POST['ef_notifications_name'] = 'ef-selected-users[]';
		$_POST['user_group_ids']        = array( $user->ID, $other->ID );
		$this->send( 'save_notifications' );
		$this->assertEqualsCanonicalizing(
			array( 'following-user', 'following-editor' ),
			$edit_flow->notifications->get_following_users( $post_id )
		);

		$_GET['_wpnonce'] = wp_create_nonce( 'ef_notifications_user_post_subscription' );
		$_GET['post_id']  = $post_id;
		$_GET['method']   = 'unfollow';
		$this->send( 'ef_notifications_user_post_subscription' );
		$this->assertSame( array( 'following-editor' ), $edit_flow->notifications->get_following_users( $post_id ) );

		$_GET['method'] = 'follow';
		$this->send( 'ef_notifications_user_post_subscription' );
		$this->assertEqualsCanonicalizing(
			array( 'following-user', 'following-editor' ),
			$edit_flow->notifications->get_following_users( $post_id )
		);
	}

	/**
	 * Data provider for roles that can edit post subscriptions.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function data_subscription_roles(): array {
		return array(
			'administrator' => array( 'administrator' ),
			'editor'        => array( 'editor' ),
		);
	}

	/**
	 * Send an AJAX request.
	 *
	 * @param string $action AJAX action name.
	 */
	private function send( string $action ): void {
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
	}
}
