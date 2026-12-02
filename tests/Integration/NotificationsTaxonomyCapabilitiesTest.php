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

	/**
	 * Capability in use before each test.
	 *
	 * @var string
	 */
	private $original_cap;

	protected function setUp(): void {
		parent::setUp();

		global $edit_flow;
		$edit_flow->notifications->install();
		$this->original_cap = $edit_flow->notifications->edit_post_subscriptions_cap;
	}

	protected function tearDown(): void {
		global $edit_flow;
		$edit_flow->notifications->edit_post_subscriptions_cap = $this->original_cap;
		$edit_flow->notifications->register_taxonomies();

		parent::tearDown();
	}

	/**
	 * Followers are assigned by those who can edit subscriptions, and their terms managed by administrators.
	 */
	public function test_taxonomy_capabilities(): void {
		$this->assertEquals(
			(object) array(
				'manage_terms' => 'manage_options',
				'edit_terms'   => 'manage_options',
				'delete_terms' => 'manage_options',
				'assign_terms' => 'edit_post_subscriptions',
			),
			get_taxonomy( 'following_users' )->cap
		);
	}

	/**
	 * The filtered capability is the one the taxonomy is registered with.
	 */
	public function test_taxonomy_uses_filtered_capability(): void {
		global $edit_flow;

		add_filter(
			'ef_edit_post_subscriptions_cap',
			static function () {
				return 'edit_others_posts';
			}
		);
		$edit_flow->notifications->init();

		$this->assertSame( 'edit_others_posts', get_taxonomy( 'following_users' )->cap->assign_terms );
	}

	/**
	 * Saving a post only changes its followers for users who can edit subscriptions.
	 *
	 * @dataProvider data_tax_input
	 *
	 * @param string $role    Role of the user saving the post.
	 * @param bool   $changes Whether the followers should change.
	 */
	public function test_tax_input_requires_edit_post_subscriptions( string $role, bool $changes ): void {
		global $edit_flow;

		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		$other   = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $user_id,
			)
		);
		$edit_flow->notifications->follow_post_user( $post_id, $user_id );
		$before = $edit_flow->notifications->get_following_users( $post_id );

		wp_set_current_user( $user_id );
		wp_update_post(
			array(
				'ID'        => $post_id,
				'tax_input' => array( 'following_users' => array( $other->user_login ) ),
			)
		);

		$this->assertSame(
			$changes ? array( $other->user_login ) : $before,
			$edit_flow->notifications->get_following_users( $post_id )
		);
	}

	/**
	 * Data provider for saving followers with a post.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function data_tax_input(): array {
		return array(
			'contributor' => array( 'contributor', false ),
			'author'      => array( 'author', true ),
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
