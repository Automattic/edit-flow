<?php
/**
 * Calendar integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

class CalendarTest extends TestCase {

	protected static $admin_user_id;
	protected static $EF_Calendar;

	public static function wpSetUpBeforeClass( $factory ) {
		global $edit_flow;

		self::$admin_user_id = $factory->user->create( array( 'role' => 'administrator' ) );

		$edit_flow->custom_status->install();
		$edit_flow->custom_status->init();

		$edit_flow->calendar->install();
		$edit_flow->calendar->init();
	}

	public static function wpTearDownAfterClass() {
		self::delete_user( self::$admin_user_id );
	}

	/**
	 * Test that calendar has default custom statuses
	 */
	public function test_calendar_custom_statuses() {
		global $edit_flow;

		$statuses = array_map(
			function ( $status ) {
				return $status->name;
			},
			$edit_flow->calendar->get_calendar_post_stati()
		);

		$this->assertContains( 'future', $statuses );
		$this->assertContains( 'pitch', $statuses );
	}

	/**
	 * With custom statuses turned off, the calendar falls back to core's statuses.
	 * Draft comes first in that list, and must not be dropped.
	 */
	public function test_calendar_post_stati_include_core_statuses_when_custom_statuses_disabled() {
		global $edit_flow;

		$options          = $edit_flow->custom_status->module->options;
		$original_enabled = $options->enabled;
		$options->enabled = 'off';

		try {
			$statuses = wp_list_pluck( $edit_flow->calendar->get_calendar_post_stati(), 'name' );
		} finally {
			$options->enabled = $original_enabled;
		}

		$this->assertContains( 'draft', $statuses );
		$this->assertContains( 'pending', $statuses );
		$this->assertContains( 'future', $statuses );
		$this->assertContains( 'publish', $statuses );
	}

	/**
	 * Test that calendar can show registered status
	 */
	public function test_calendar_custom_statuses_registered() {
		global $edit_flow;

		$new_custom_status = array(
			'term' => __( 'New Custom Status' ),
			'args' => array(
				'slug'        => 'new-custom-status',
				'description' => 'description',
				'position'    => 6,
			),
		);

		$edit_flow->custom_status->add_custom_status( $new_custom_status['term'], $new_custom_status['args'] );

		$statuses = array_map(
			function ( $status ) {
				return $status->name;
			},
			$edit_flow->calendar->get_calendar_post_stati()
		);

		$this->assertContains( 'future', $statuses );
	}

	/**
	 * A create-post capability filter that returns something other than a capability
	 * name falls back to the default instead of causing a fatal error.
	 */
	public function test_invalid_create_post_cap_falls_back_to_default(): void {
		global $edit_flow;

		add_filter( 'ef_calendar_create_post_cap', '__return_null' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$edit_flow->calendar->init();

		$read_cap = \Closure::bind(
			function () {
				return $this->create_post_cap;
			},
			$edit_flow->calendar,
			\EF_Calendar::class
		);
		$this->assertSame( 'edit_posts', $read_cap() );
	}

	/**
	 * The user dropdown for editable user fields is the same for every post, so the
	 * calendar must build it once per request rather than once per post.
	 */
	public function test_editable_user_dropdown_is_built_once() {
		global $edit_flow;

		$builds  = 0;
		$counter = function ( $args ) use ( &$builds ) {
			++$builds;
			return $args;
		};
		add_filter( 'wp_dropdown_users_args', $counter );

		$first  = $edit_flow->calendar->get_editable_html( 'user', '' );
		$second = $edit_flow->calendar->get_editable_html( 'user', '' );

		remove_filter( 'wp_dropdown_users_args', $counter );

		// An earlier test may already have built it for this request, so allow 0 or 1.
		$this->assertLessThanOrEqual( 1, $builds, 'The user dropdown should only be built once.' );
		$this->assertSame( $first, $second );
		$this->assertStringContainsString( '<select', $first );
	}

	/**
	 * The calendar's author filter only needs each user's ID and display name, so it must
	 * not load every user's meta, and the ID must stay an integer for the React filter.
	 */
	public function test_calendar_users_skip_user_meta_and_keep_integer_ids() {
		global $edit_flow;

		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		clean_user_cache( $user_id );

		$users = $edit_flow->calendar->get_calendar_frontend_config()['USERS'];

		$this->assertContains( $user_id, wp_list_pluck( $users, 'id' ), 'User IDs should be integers.' );
		$this->assertFalse( wp_cache_get( $user_id, 'user_meta' ), 'Listing users should not prime their meta cache.' );
	}

	/**
	 * The calendar shows every post for the week on one screen, so it must not ask
	 * MySQL to count rows for pagination.
	 */
	public function test_calendar_week_query_skips_found_rows() {
		global $edit_flow;

		$sql     = array();
		$capture = function ( $request ) use ( &$sql ) {
			$sql[] = $request;
			return $request;
		};
		add_filter( 'posts_request', $capture );

		$edit_flow->calendar->start_date   = gmdate( 'Y-m-d' );
		$edit_flow->calendar->current_week = 1;
		$edit_flow->calendar->get_calendar_posts_for_week();

		remove_filter( 'posts_request', $capture );

		$this->assertNotEmpty( $sql );
		$this->assertStringNotContainsString( 'SQL_CALC_FOUND_ROWS', implode( "\n", $sql ) );
	}
}
