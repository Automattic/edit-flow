<?php
/**
 * Capabilities of the taxonomy that stores post followers.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

class NotificationsTaxonomyCapabilitiesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		global $edit_flow;
		$edit_flow->notifications->install();
	}

	/**
	 * Followers are assigned only by the module, and their terms managed by administrators.
	 */
	public function test_taxonomy_capabilities(): void {
		$this->assertEquals(
			(object) array(
				'manage_terms' => 'manage_options',
				'edit_terms'   => 'manage_options',
				'delete_terms' => 'manage_options',
				'assign_terms' => 'do_not_allow',
			),
			get_taxonomy( 'following_users' )->cap
		);
	}

	/**
	 * Terms submitted with a post don't change its followers.
	 *
	 * @dataProvider data_roles
	 *
	 * @param string $role Role of the user saving the post.
	 */
	public function test_tax_input_does_not_change_followers( string $role ): void {
		global $edit_flow;

		$user  = self::factory()->user->create_and_get( array( 'role' => $role ) );
		$other = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		wp_set_current_user( $user->ID );
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $user->ID,
			)
		);
		$edit_flow->notifications->follow_post_user( $post_id, $user->ID );

		wp_update_post(
			array(
				'ID'        => $post_id,
				'tax_input' => array( 'following_users' => array( $other->user_login ) ),
			)
		);

		$this->assertSame( array( $user->user_login ), $edit_flow->notifications->get_following_users( $post_id ) );
	}

	/**
	 * Data provider for roles that can edit their own drafts.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function data_roles(): array {
		return array(
			'administrator' => array( 'administrator' ),
			'editor'        => array( 'editor' ),
			'author'        => array( 'author' ),
			'contributor'   => array( 'contributor' ),
		);
	}

	/**
	 * Saving a post with the notifications meta box sets the followers.
	 *
	 * @dataProvider data_subscription_roles
	 *
	 * @param string $role Role of the user saving the post.
	 */
	public function test_meta_box_save_sets_followers( string $role ): void {
		global $edit_flow;

		$user  = self::factory()->user->create_and_get( array( 'role' => $role ) );
		$other = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		wp_set_current_user( $user->ID );
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $user->ID,
			)
		);

		$_POST['ef_notifications_nonce'] = wp_create_nonce( 'save_user_usergroups' );
		$_POST['ef-save_followers']      = '1';
		$_POST['ef-selected-users']      = array( $other->ID );
		wp_update_post( array( 'ID' => $post_id ) );

		$this->assertEqualsCanonicalizing(
			array( $user->user_login, $other->user_login ),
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
	 * The module still follows and unfollows on a contributor's behalf.
	 */
	public function test_module_follows_and_unfollows_for_contributor(): void {
		global $edit_flow;

		$contributor = self::factory()->user->create_and_get(
			array(
				'role'       => 'contributor',
				'user_login' => 'following-contributor',
			)
		);
		wp_set_current_user( $contributor->ID );
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $contributor->ID,
			)
		);

		$this->assertTrue( $edit_flow->notifications->follow_post_user( $post_id, $contributor->ID ) );
		$this->assertSame( array( $contributor->user_login ), $edit_flow->notifications->get_following_users( $post_id ) );

		$this->assertTrue( $edit_flow->notifications->unfollow_post_user( $post_id, $contributor->ID ) );
		$this->assertSame( array(), $edit_flow->notifications->get_following_users( $post_id ) );
	}

	/**
	 * Subscribing the current user and author with a post works for contributors.
	 */
	public function test_auto_subscribe_for_contributor(): void {
		global $edit_flow;

		$contributor = self::factory()->user->create_and_get( array( 'role' => 'contributor' ) );
		$author      = self::factory()->user->create_and_get( array( 'role' => 'author' ) );
		wp_set_current_user( $contributor->ID );
		$post = self::factory()->post->create_and_get( array( 'post_author' => $author->ID ) );

		$edit_flow->notifications->save_post_following_users( $post );

		$this->assertEqualsCanonicalizing(
			array( $contributor->user_login, $author->user_login ),
			$edit_flow->notifications->get_following_users( $post->ID )
		);
	}

	/**
	 * An editorial comment subscribes the commenter and the author, including contributors.
	 */
	public function test_editorial_comment_subscribes_contributor_author(): void {
		global $edit_flow;

		$contributor = self::factory()->user->create_and_get( array( 'role' => 'contributor' ) );
		wp_set_current_user( $contributor->ID );
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $contributor->ID,
			)
		);
		$comment = self::factory()->comment->create_and_get(
			array(
				'comment_post_ID' => $post_id,
				'comment_type'    => 'editorial-comment',
				'user_id'         => $contributor->ID,
			)
		);

		$edit_flow->notifications->notification_comment( $comment );

		$this->assertSame( array( $contributor->user_login ), $edit_flow->notifications->get_following_users( $post_id ) );
	}
}
