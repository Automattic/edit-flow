<?php
/**
 * Editorial Comments AJAX integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use WPAjaxDieContinueException;
use WPAjaxDieStopException;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class EditorialCommentsAjaxTest extends AjaxTestCase {

	protected function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
	}

	/**
	 * Test: Successfully inserting an editorial comment
	 */
	public function test_insert_comment_success(): void {
		// Create author user who can edit posts
		$author_user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author_user_id );

		// Create a draft post owned by this author
		$post_id = $this->factory->post->create( array(
			'post_title'  => 'Test Post',
			'post_status' => 'draft',
			'post_author' => $author_user_id,
		) );

		// Set up the AJAX request
		$_POST['_nonce']  = wp_create_nonce( 'ef-insert-editorial-comment-' . $post_id );
		$_POST['post_id'] = $post_id;
		$_POST['parent']  = 0;
		$_POST['content'] = 'This is a test editorial comment.';

		// Ensure global variables are set properly for the AJAX handler
		global $current_user, $user_ID;
		$current_user = wp_get_current_user();
		$user_ID      = $author_user_id;

		$exception_caught = false;
		try {
			$this->_handleAjax( 'editflow_ajax_insert_comment' );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected - WP_Ajax_Response::send() calls wp_die()
			$exception_caught = true;
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			// If we get a stop exception, the comment was NOT created successfully
			$this->fail( 'AJAX handler failed with error: ' . $e->getMessage() . "\nResponse: " . $this->_last_response );
		}

		$this->assertTrue( $exception_caught, 'Expected WPAjaxDieContinueException to be thrown' );

		// Verify the response contains the comment HTML
		$this->assertStringContainsString( 'This is a test editorial comment.', $this->_last_response );
		$this->assertStringContainsString( 'editorial-comment', $this->_last_response );

		// Extract comment ID from the XML response
		if ( preg_match( '/<comment id=\'(\d+)\'/', $this->_last_response, $matches ) ) {
			$comment_id = (int) $matches[1];
			$this->assertGreaterThan( 0, $comment_id, 'Comment ID should be extracted from response' );

			// Verify comment exists in database
			global $wpdb;
			$comment_exists = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_ID = %d AND comment_type = %s",
				$comment_id,
				'editorial-comment'
			) );

			$this->assertEquals( 1, $comment_exists, 'Comment should exist in database' );
		} else {
			$this->fail( 'Could not extract comment ID from response' );
		}
	}

	/**
	 * The server records who was notified, ignoring what the browser sends, and each
	 * reader sees the list joined in their own language.
	 */
	public function test_insert_comment_records_who_was_notified(): void {
		global $edit_flow, $current_user, $user_ID;

		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$ann_id    = $this->factory->user->create( array(
			'role'         => 'editor',
			'display_name' => 'Ann Editor',
		) );
		$bob_id    = $this->factory->user->create( array(
			'role'         => 'editor',
			'display_name' => 'Bob Editor',
		) );
		$post      = $this->factory->post->create_and_get( array( 'post_author' => $author_id ) );
		$edit_flow->notifications->follow_post_user( $post, array( $author_id, $ann_id, $bob_id ) );
		$usergroup = $edit_flow->user_groups->add_usergroup( array( 'name' => 'Copy Desk' ) );
		$edit_flow->notifications->follow_post_usergroups( $post, array( (int) $usergroup->term_id ) );

		wp_set_current_user( $author_id );
		$current_user = wp_get_current_user();
		$user_ID      = $author_id;

		$_POST['_nonce']       = wp_create_nonce( 'ef-insert-editorial-comment-' . $post->ID );
		$_POST['post_id']      = $post->ID;
		$_POST['parent']       = 0;
		$_POST['content']      = 'Please check the second paragraph.';
		$_POST['notification'] = 'The whole newsroom';

		try {
			$this->_handleAjax( 'editflow_ajax_insert_comment' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		$this->assertSame( 1, preg_match( '/<comment id=\'(\d+)\'/', $this->_last_response, $matches ) );
		$comment_id = (int) $matches[1];

		// The commenter isn't listed; followers and the followed group are.
		$this->assertSame(
			array(
				'users'      => array( $ann_id, $bob_id ),
				'usergroups' => array( (int) $usergroup->term_id ),
			),
			get_comment_meta( $comment_id, 'notified', true )
		);
		$this->assertSame( '', get_comment_meta( $comment_id, 'notification_list', true ) );
		$this->assertSame( 'Ann Editor, Bob Editor, and Copy Desk', $edit_flow->editorial_comments->get_notified_list( $comment_id ) );

		add_filter(
			'gettext',
			static function ( $translation, $text, $domain ) {
				return ( 'default' === $domain && '%1$s, and %2$s' === $text ) ? '%1$s und %2$s' : $translation;
			},
			10,
			3
		);
		$this->assertSame( 'Ann Editor, Bob Editor und Copy Desk', $edit_flow->editorial_comments->get_notified_list( $comment_id ) );
	}

	public function test_notified_list_falls_back_to_the_text_saved_by_older_versions(): void {
		global $edit_flow;

		$post_id    = $this->factory->post->create();
		$comment_id = $this->factory->comment->create( array( 'comment_post_ID' => $post_id ) );
		add_comment_meta( $comment_id, 'notification_list', 'Ann Editor and Copy Desk.' );

		$this->assertSame( 'Ann Editor and Copy Desk.', $edit_flow->editorial_comments->get_notified_list( $comment_id ) );
	}

	/**
	 * Test: Insert comment fails with invalid nonce
	 */
	public function test_insert_comment_invalid_nonce(): void {
		$author_user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author_user_id );

		$post_id = $this->factory->post->create( array(
			'post_status' => 'draft',
			'post_author' => $author_user_id,
		) );

		$_POST['_nonce']  = 'invalid_nonce';
		$_POST['post_id'] = $post_id;
		$_POST['content'] = 'Test comment';

		$this->expectException( WPAjaxDieStopException::class );
		$this->_handleAjax( 'editflow_ajax_insert_comment' );
	}

	/**
	 * Test: Insert comment fails without edit_post capability
	 */
	public function test_insert_comment_no_permission(): void {
		// Create a subscriber (cannot edit posts)
		$subscriber_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );

		// Create a post owned by someone else
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$post_id   = $this->factory->post->create( array(
			'post_status' => 'draft',
			'post_author' => $author_id,
		) );

		$_POST['_nonce']  = wp_create_nonce( 'ef-insert-editorial-comment-' . $post_id );
		$_POST['post_id'] = $post_id;
		$_POST['content'] = 'Test comment';

		$this->expectException( WPAjaxDieStopException::class );
		$this->_handleAjax( 'editflow_ajax_insert_comment' );
	}

	/**
	 * Test: Insert comment fails with empty content
	 */
	public function test_insert_comment_empty_content(): void {
		$author_user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author_user_id );

		$post_id = $this->factory->post->create( array(
			'post_status' => 'draft',
			'post_author' => $author_user_id,
		) );

		$_POST['_nonce']  = wp_create_nonce( 'ef-insert-editorial-comment-' . $post_id );
		$_POST['post_id'] = $post_id;
		$_POST['content'] = '';

		$this->expectException( WPAjaxDieStopException::class );
		$this->_handleAjax( 'editflow_ajax_insert_comment' );
	}

	/**
	 * Test: Insert comment fails with whitespace-only content
	 */
	public function test_insert_comment_whitespace_content(): void {
		$author_user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author_user_id );

		$post_id = $this->factory->post->create( array(
			'post_status' => 'draft',
			'post_author' => $author_user_id,
		) );

		$_POST['_nonce']  = wp_create_nonce( 'ef-insert-editorial-comment-' . $post_id );
		$_POST['post_id'] = $post_id;
		$_POST['content'] = '   ';

		$this->expectException( WPAjaxDieStopException::class );
		$this->_handleAjax( 'editflow_ajax_insert_comment' );
	}

	/**
	 * Test: Author display name with a special character is stored verbatim.
	 *
	 * Regression: the handler previously passed the display name through
	 * esc_sql() before handing it to wp_insert_comment(), which itself escapes
	 * via $wpdb->prepare(). The double escape meant a name like "O'Brien" was
	 * persisted as "O\'Brien".
	 */
	public function test_insert_comment_does_not_double_escape_author_name(): void {
		$author_user_id = $this->factory->user->create( array(
			'role'         => 'author',
			'display_name' => "O'Brien",
		) );
		wp_set_current_user( $author_user_id );

		$post_id = $this->factory->post->create( array(
			'post_status' => 'draft',
			'post_author' => $author_user_id,
		) );

		$_POST['_nonce']  = wp_create_nonce( 'ef-insert-editorial-comment-' . $post_id );
		$_POST['post_id'] = $post_id;
		$_POST['parent']  = 0;
		$_POST['content'] = 'Comment from O\'Brien';

		global $current_user, $user_ID;
		$current_user = wp_get_current_user();
		$user_ID      = $author_user_id;

		try {
			$this->_handleAjax( 'editflow_ajax_insert_comment' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		preg_match( '/<comment id=\'(\d+)\'/', $this->_last_response, $matches );
		$this->assertNotEmpty( $matches, 'Comment ID should be extracted from response.' );

		$comment = get_comment( (int) $matches[1] );
		$this->assertSame( "O'Brien", $comment->comment_author, 'Author should be stored verbatim without escape sequences.' );
	}

	/**
	 * Test: a reply whose parent comment belongs to a different post is rejected, so a comment
	 * cannot be threaded under an unrelated post's comment.
	 */
	public function test_insert_comment_rejects_reply_parent_from_another_post(): void {
		$author_user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author_user_id );

		$post_a = $this->factory->post->create( array(
			'post_status' => 'draft',
			'post_author' => $author_user_id,
		) );
		$post_b = $this->factory->post->create( array(
			'post_status' => 'draft',
			'post_author' => $author_user_id,
		) );

		$parent_on_a = $this->factory->comment->create( array(
			'comment_post_ID' => $post_a,
			'comment_type'    => 'editorial-comment',
		) );

		$_POST['_nonce']  = wp_create_nonce( 'ef-insert-editorial-comment-' . $post_b );
		$_POST['post_id'] = $post_b;
		$_POST['parent']  = $parent_on_a;
		$_POST['content'] = 'Reply pointed at another post';

		global $current_user, $user_ID;
		$current_user = wp_get_current_user();
		$user_ID      = $author_user_id;

		$this->expectException( WPAjaxDieStopException::class );
		$this->_handleAjax( 'editflow_ajax_insert_comment' );
	}

	/**
	 * Test: a reply whose parent is an editorial comment on the same post is accepted and
	 * threaded under that parent.
	 */
	public function test_insert_comment_allows_reply_parent_on_same_post(): void {
		$author_user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author_user_id );

		$post_id = $this->factory->post->create( array(
			'post_status' => 'draft',
			'post_author' => $author_user_id,
		) );

		$parent = $this->factory->comment->create( array(
			'comment_post_ID' => $post_id,
			'comment_type'    => 'editorial-comment',
		) );

		$_POST['_nonce']  = wp_create_nonce( 'ef-insert-editorial-comment-' . $post_id );
		$_POST['post_id'] = $post_id;
		$_POST['parent']  = $parent;
		$_POST['content'] = 'A valid threaded reply';

		global $current_user, $user_ID;
		$current_user = wp_get_current_user();
		$user_ID      = $author_user_id;

		$caught = false;
		try {
			$this->_handleAjax( 'editflow_ajax_insert_comment' );
		} catch ( WPAjaxDieContinueException $e ) {
			$caught = true;
			unset( $e );
		}

		$this->assertTrue( $caught, 'A reply with a valid same-post parent should succeed.' );

		preg_match( '/<comment id=\'(\d+)\'/', $this->_last_response, $matches );
		$this->assertNotEmpty( $matches, 'Comment ID should be extracted from response.' );

		$comment = get_comment( (int) $matches[1] );
		$this->assertSame( (int) $parent, (int) $comment->comment_parent, 'Reply should be threaded under the parent.' );
	}

	/**
	 * Test: a comment's GMT date is the GMT equivalent of its local date, on a site
	 * that isn't set to UTC.
	 */
	public function test_insert_comment_stores_gmt_date_in_gmt(): void {
		update_option( 'timezone_string', 'America/New_York' );

		$author_user_id = $this->factory->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author_user_id );

		$post_id = $this->factory->post->create( array(
			'post_status' => 'draft',
			'post_author' => $author_user_id,
		) );

		$_POST['_nonce']  = wp_create_nonce( 'ef-insert-editorial-comment-' . $post_id );
		$_POST['post_id'] = $post_id;
		$_POST['parent']  = 0;
		$_POST['content'] = 'Check the dates.';

		global $current_user, $user_ID;
		$current_user = wp_get_current_user();
		$user_ID      = $author_user_id;

		try {
			$this->_handleAjax( 'editflow_ajax_insert_comment' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		preg_match( '/<comment id=\'(\d+)\'/', $this->_last_response, $matches );
		$this->assertNotEmpty( $matches, 'Comment ID should be extracted from response.' );

		$comment = get_comment( (int) $matches[1] );
		$this->assertNotSame( $comment->comment_date, $comment->comment_date_gmt, 'New York is never at UTC, so the two dates should differ.' );
		$this->assertSame( get_gmt_from_date( $comment->comment_date ), $comment->comment_date_gmt );
	}
}
