<?php
/**
 * Integration tests for notifications sent with no current user.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Status changes made with nobody logged in, such as WP-Cron publishing a
 * scheduled post, still notify the people following the post.
 */
class NotificationsWithoutUserTest extends TestCase {

	protected static $author_id;

	/**
	 * Webhook request bodies captured during a test.
	 *
	 * @var string[]
	 */
	private $webhook_bodies = array();

	public static function wpSetUpBeforeClass( $factory ) {
		global $edit_flow;

		$edit_flow->custom_status->install();
		$edit_flow->custom_status->init();
		$edit_flow->notifications->install();
		$edit_flow->notifications->init();

		self::$author_id = $factory->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Wren Writer',
				'user_email'   => 'wren@example.com',
			)
		);
	}

	public static function wpTearDownAfterClass() {
		self::delete_user( self::$author_id );
	}

	protected function tearDown(): void {
		global $edit_flow;

		// The mailer is shared, and other tests read the first email in it.
		reset_phpmailer_instance();
		$edit_flow->notifications->module->options->send_to_webhook = 'off';
		$edit_flow->notifications->module->options->webhook_url     = '';
		parent::tearDown();
	}

	/**
	 * Create a scheduled post followed by its author, then log everybody out.
	 *
	 * @return \WP_Post The post.
	 */
	private function create_followed_scheduled_post(): \WP_Post {
		global $edit_flow;

		$post = self::factory()->post->create_and_get(
			array(
				'post_author' => self::$author_id,
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);
		$edit_flow->notifications->follow_post_user( $post, self::$author_id );

		wp_set_current_user( 0 );
		reset_phpmailer_instance();

		return $post;
	}

	/**
	 * Get the one email sent to the post author.
	 *
	 * @return array The sent email.
	 */
	private function get_email_to_author(): array {
		$emails = array_values(
			array_filter(
				tests_retrieve_phpmailer_instance()->mock_sent,
				static function ( $email ) {
					return 'wren@example.com' === $email['to'][0][0];
				}
			)
		);
		$this->assertCount( 1, $emails, 'The follower should be sent one email.' );

		return $emails[0];
	}

	/**
	 * Capture webhook requests instead of sending them.
	 *
	 * @param false|array $response A preemptive response.
	 * @param array       $args     Request arguments.
	 * @return array A successful response.
	 */
	public function capture_webhook( $response, $args ) {
		$this->webhook_bodies[] = $args['body'];

		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * @covers EF_Notifications::notification_status_change
	 */
	public function test_publishing_a_scheduled_post_with_no_user_emails_followers(): void {
		$post = $this->create_followed_scheduled_post();

		// What WP-Cron does when a scheduled post is due.
		wp_publish_post( $post );

		$email = $this->get_email_to_author();
		$this->assertStringContainsString( 'was published by WordPress Scheduler', $email['body'] );
		$this->assertStringContainsString( 'Edit: ' . admin_url( 'post.php?post=' . $post->ID . '&action=edit' ), $email['body'] );
	}

	/**
	 * @covers EF_Notifications::notification_status_change
	 */
	public function test_publishing_a_scheduled_post_with_no_user_names_the_scheduler_in_the_webhook(): void {
		global $edit_flow;

		$post = $this->create_followed_scheduled_post();

		$edit_flow->notifications->module->options->send_to_webhook = 'on';
		$edit_flow->notifications->module->options->webhook_url     = 'https://hooks.example.com/edit-flow';
		add_filter( 'pre_http_request', array( $this, 'capture_webhook' ), 10, 2 );

		wp_publish_post( $post );

		$this->assertCount( 1, $this->webhook_bodies, 'One webhook request should be sent.' );
		$payload = json_decode( $this->webhook_bodies[0], true );
		$this->assertStringStartsWith( '*WordPress Scheduler* changed the status of', $payload['text'] );
	}

	/**
	 * @covers EF_Notifications::notification_status_change
	 */
	public function test_creating_a_post_with_no_user_names_the_scheduler(): void {
		global $edit_flow;

		$post = self::factory()->post->create_and_get(
			array(
				'post_author' => self::$author_id,
				'post_status' => 'draft',
			)
		);
		$edit_flow->notifications->follow_post_user( $post, self::$author_id );
		wp_set_current_user( 0 );
		reset_phpmailer_instance();

		$edit_flow->notifications->notification_status_change( 'draft', 'new', $post );

		$email = $this->get_email_to_author();
		$this->assertStringContainsString( ') was created by WordPress Scheduler', $email['body'] );
	}
}
