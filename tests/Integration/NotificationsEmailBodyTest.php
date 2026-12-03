<?php
/**
 * Notification email body integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use EF_Editorial_Comments;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Notification emails identify people by display name.
 */
class NotificationsEmailBodyTest extends TestCase {

	protected static $editor_id;

	public static function wpSetUpBeforeClass( $factory ) {
		global $edit_flow;

		$edit_flow->custom_status->install();
		$edit_flow->custom_status->init();
		$edit_flow->notifications->install();
		$edit_flow->notifications->init();

		self::$editor_id = $factory->user->create(
			array(
				'role'         => 'editor',
				'display_name' => 'Erin Editor',
				'user_email'   => 'erin@example.com',
			)
		);
	}

	public static function wpTearDownAfterClass() {
		self::delete_user( self::$editor_id );
	}

	protected function tearDown(): void {
		// The mailer is shared, and other tests read the first email in it.
		reset_phpmailer_instance();
		parent::tearDown();
	}

	/**
	 * Create a post followed by its author, and act as the editor.
	 *
	 * @param string $role        Role of the post author.
	 * @param string $post_status Status of the post.
	 * @return \WP_Post The post.
	 */
	private function create_followed_post( string $role, string $post_status ): \WP_Post {
		global $edit_flow;

		$author_id = self::factory()->user->create(
			array(
				'role'         => $role,
				'display_name' => 'Wren Writer',
				'user_email'   => 'wren@example.com',
			)
		);
		$post      = self::factory()->post->create_and_get(
			array(
				'post_author' => $author_id,
				'post_status' => $post_status,
				'post_date'   => 'future' === $post_status ? gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) : '2020-01-01 12:00:00',
			)
		);
		$edit_flow->notifications->follow_post_user( $post, $author_id );

		wp_set_current_user( self::$editor_id );
		reset_phpmailer_instance();

		return $post;
	}

	/**
	 * Get the one email sent to the post author.
	 *
	 * @return object The sent email.
	 */
	private function get_email_to_author(): object {
		$emails = array_values(
			array_filter(
				tests_retrieve_phpmailer_instance()->mock_sent,
				static function ( $email ) {
					return 'wren@example.com' === $email['to'][0][0];
				}
			)
		);
		$this->assertCount( 1, $emails, 'The post author should be sent one email.' );

		return (object) $emails[0];
	}

	/**
	 * Data provider covering every status change message.
	 *
	 * @return array[]
	 */
	public static function data_status_changes(): array {
		return array(
			'created'        => array( 'contributor', 'draft', 'new', ') was created by Erin Editor' ),
			'trashed'        => array( 'contributor', 'trash', 'draft', 'was moved to the trash by Erin Editor' ),
			'restored'       => array( 'contributor', 'draft', 'trash', 'was restored from the trash by Erin Editor' ),
			'scheduled'      => array( 'author', 'future', 'draft', 'was scheduled by Erin Editor. It will be published on ' ),
			'published'      => array( 'author', 'publish', 'draft', 'was published by Erin Editor' ),
			'unpublished'    => array( 'contributor', 'draft', 'publish', 'was unpublished by Erin Editor' ),
			'status changed' => array( 'contributor', 'assigned', 'pending', ') was changed by Erin Editor' ),
		);
	}

	/**
	 * Each recipient gets the email in their own language, not the acting user's.
	 *
	 * @covers EF_Notifications::send_email
	 */
	public function test_status_change_email_uses_the_recipient_locale(): void {
		global $edit_flow;

		add_filter(
			'get_available_languages',
			static function ( $languages ) {
				return array_merge( $languages, array( 'de_DE' ) );
			}
		);
		add_filter(
			'gettext',
			static function ( $text, $untranslated, $domain ) {
				return ( 'edit-flow' === $domain && 'de_DE' === get_locale() && 'Created: "%3$s" (%2$s)' === substr( $untranslated, 7 ) ) ? '[%1$s] Erstellt: "%3$s" (%2$s)' : $text;
			},
			10,
			3
		);

		$post = $this->create_followed_post( 'contributor', 'draft' );
		update_user_meta( (int) $post->post_author, 'locale', 'de_DE' );

		$edit_flow->notifications->notification_status_change( 'draft', 'new', $post );
		$email = $this->get_email_to_author();

		$this->assertStringContainsString( 'Erstellt:', $email->subject );
		$this->assertSame( 'en_US', get_locale(), 'The locale should be restored after sending.' );
		$this->assertFalse( get_post_status_object( 'draft' )->_builtin, "Edit Flow's draft status should still be registered after switching locale." );
	}

	/**
	 * @covers EF_Notifications::notification_status_change
	 */
	public function test_new_post_email_translates_the_old_status(): void {
		global $edit_flow;

		add_filter(
			'gettext_with_context',
			static function ( $text, $untranslated, $context, $domain ) {
				return ( 'edit-flow' === $domain && 'New' === $untranslated && 'post status' === $context ) ? 'Nuevo' : $text;
			},
			10,
			4
		);

		$post = $this->create_followed_post( 'contributor', 'draft' );
		$edit_flow->notifications->notification_status_change( 'draft', 'new', $post );
		$email = $this->get_email_to_author();

		$this->assertStringContainsString( 'Nuevo => ', $email->body );
	}

	/**
	 * @dataProvider data_status_changes
	 *
	 * @covers EF_Notifications::notification_status_change
	 *
	 * @param string $role       Role of the post author.
	 * @param string $new_status New post status.
	 * @param string $old_status Old post status.
	 * @param string $expected   Text expected in the body.
	 */
	public function test_status_change_email_uses_display_names( string $role, string $new_status, string $old_status, string $expected ): void {
		global $edit_flow;

		$post = $this->create_followed_post( $role, $new_status );
		$edit_flow->notifications->notification_status_change( $new_status, $old_status, $post );
		$email = $this->get_email_to_author();

		$this->assertStringContainsString( $expected, $email->body );
		$this->assertStringContainsString( 'Author: Wren Writer', $email->body );
		$this->assertStringNotContainsString( '@', $email->body, 'The body should not contain an email address.' );
		$this->assertStringNotContainsString( 'erin@example.com', $email->header );
	}

	/**
	 * @covers EF_Notifications::notification_comment
	 */
	public function test_editorial_comment_email_uses_display_names(): void {
		global $edit_flow;

		$post    = $this->create_followed_post( 'contributor', 'pending' );
		$comment = self::factory()->comment->create_and_get(
			array(
				'comment_post_ID'  => $post->ID,
				'comment_type'     => EF_Editorial_Comments::comment_type,
				'comment_approved' => EF_Editorial_Comments::comment_type,
				'comment_content'  => 'Please add a source.',
				'user_id'          => self::$editor_id,
			)
		);
		$edit_flow->notifications->notification_comment( $comment );
		$email = $this->get_email_to_author();

		$this->assertStringContainsString( 'Erin Editor said on ', $email->body );
		$this->assertStringContainsString( 'Please add a source.', $email->body );
		$this->assertStringNotContainsString( '@', $email->body, 'The body should not contain an email address.' );
		$this->assertStringNotContainsString( 'erin@example.com', $email->header );
	}
}
