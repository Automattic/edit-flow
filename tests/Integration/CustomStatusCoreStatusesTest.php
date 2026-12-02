<?php
/**
 * Tests for how custom statuses coexist with core's own post statuses.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use EF_Custom_Status;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Test that custom status terms are managed by administrators, separately from core's statuses.
 *
 * @covers EF_Custom_Status::register_custom_statuses
 * @covers EF_Custom_Status::get_custom_statuses
 * @covers EF_Custom_Status::is_restricted_status
 * @covers EF_Custom_Status::ajax_inline_save_status
 */
class CustomStatusCoreStatusesTest extends TestCase {

	/**
	 * Custom status module instance.
	 *
	 * @var EF_Custom_Status
	 */
	protected $custom_status;

	/**
	 * Post statuses registered before the test.
	 *
	 * @var array
	 */
	protected $post_statuses;

	protected function setUp(): void {
		parent::setUp();

		global $edit_flow, $wp_post_statuses;
		$this->custom_status = $edit_flow->custom_status;
		$this->post_statuses = $wp_post_statuses;

		$this->reset_module_cache();
		$this->custom_status->install();
	}

	protected function tearDown(): void {
		global $wp_post_statuses;
		$wp_post_statuses = $this->post_statuses; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the original value.

		$this->reset_module_cache();
		unset( $_POST['inline_edit'], $_POST['status_id'], $_POST['name'] );

		parent::tearDown();
	}

	/**
	 * Every term capability resolves to the one the settings screen requires.
	 */
	public function test_taxonomy_capabilities_resolve_to_manage_options(): void {
		$caps = (array) get_taxonomy( EF_Custom_Status::taxonomy_key )->cap;

		$this->assertEqualSets( [ 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ], array_keys( $caps ) );
		$this->assertSame( [ 'manage_options' ], array_values( array_unique( $caps ) ) );
	}

	/**
	 * Status terms follow the taxonomy's own capability when a post is saved.
	 */
	public function test_saving_a_post_respects_the_status_term_capability(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$post_id = wp_insert_post(
			[
				'post_title'  => 'Example',
				'post_status' => 'draft',
				'tax_input'   => [ EF_Custom_Status::taxonomy_key => 'example-status' ],
			]
		);

		$this->assertGreaterThan( 0, $post_id );
		$this->assertNull( term_exists( 'example-status', EF_Custom_Status::taxonomy_key ) );
		$this->assertSame( [], wp_get_object_terms( $post_id, EF_Custom_Status::taxonomy_key ) );
	}

	/**
	 * Core statuses keep the registration core gave them.
	 *
	 * @dataProvider data_core_statuses
	 *
	 * @param string $slug Core status slug.
	 */
	public function test_core_status_keeps_its_registration( string $slug ): void {
		$before = clone get_post_status_object( $slug );

		$this->custom_status->add_custom_status( 'Example', [ 'slug' => $slug ] );
		$this->custom_status->register_custom_statuses();

		$this->assertEquals( $before, get_post_status_object( $slug ) );
		$this->assertNotContains( $slug, wp_list_pluck( $this->custom_status->get_custom_statuses(), 'slug' ) );
	}

	/**
	 * Core statuses that Edit Flow doesn't manage.
	 *
	 * @return array
	 */
	public static function data_core_statuses(): array {
		$slugs = [
			'publish',
			'future',
			'private',
			'trash',
			'auto-draft',
			'inherit',
			'request-pending',
			'request-confirmed',
			'request-failed',
			'request-completed',
		];

		return array_combine( $slugs, array_map( fn( $slug ) => [ $slug ], $slugs ) );
	}

	/**
	 * The restricted list covers every status that core registers, other than the two Edit Flow manages.
	 *
	 * Draft and Pending Review only count as built in until Edit Flow has registered its own versions.
	 */
	public function test_every_core_status_is_restricted_except_draft_and_pending(): void {
		$unrestricted = array_filter(
			get_post_stati( [ '_builtin' => true ] ),
			fn( $slug ) => ! $this->custom_status->is_restricted_status( $slug )
		);

		$this->assertSame( [], array_diff( $unrestricted, [ 'draft', 'pending' ] ) );
	}

	/**
	 * Published posts stay publicly viewable whichever status terms exist.
	 */
	public function test_published_posts_stay_publicly_viewable(): void {
		$post_id = self::factory()->post->create( [ 'post_status' => 'publish' ] );

		$this->custom_status->add_custom_status( 'Publish', [ 'slug' => 'publish' ] );
		$this->custom_status->register_custom_statuses();
		wp_set_current_user( 0 );
		$this->go_to( '/?p=' . $post_id );

		$this->assertTrue( is_single( $post_id ) );
	}

	/**
	 * Draft and Pending Review are registered from their terms.
	 */
	public function test_draft_and_pending_are_registered_from_their_terms(): void {
		$this->custom_status->register_custom_statuses();

		$this->assertFalse( get_post_status_object( 'draft' )->_builtin );
		$this->assertFalse( get_post_status_object( 'pending' )->_builtin );
		$this->assertContains( 'draft', wp_list_pluck( $this->custom_status->get_custom_statuses(), 'slug' ) );
	}

	/**
	 * Deleting Pending Review still removes the status.
	 */
	public function test_pending_is_not_registered_once_deleted(): void {
		$pending = $this->custom_status->get_custom_status_by( 'slug', 'pending' );

		$this->assertTrue( $this->custom_status->delete_custom_status( $pending->term_id ) );
		$this->custom_status->register_custom_statuses();

		$this->assertNull( get_post_status_object( 'pending' ) );
	}

	/**
	 * Renaming a status inline checks the slug that will be saved, not only the name as typed.
	 */
	public function test_inline_save_refuses_a_name_whose_slug_is_restricted(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$pitch = $this->custom_status->get_custom_status_by( 'slug', 'pitch' );

		$_POST['inline_edit'] = wp_create_nonce( 'custom-status-inline-edit-nonce' );
		$_POST['status_id']   = $pitch->term_id;
		$_POST['name']        = 'Auto Draft';

		try {
			$this->custom_status->ajax_inline_save_status();
			$this->fail( 'The handler should have refused the name.' );
		} catch ( \WPDieException $e ) {
			$this->assertStringContainsString( 'restricted', $e->getMessage() );
		}

		$this->assertSame( 'pitch', get_term( $pitch->term_id )->slug );
	}

	/**
	 * Reset the module's internal cache, which outlives the database rollback between tests.
	 */
	private function reset_module_cache(): void {
		$property = new \ReflectionProperty( EF_Custom_Status::class, 'custom_statuses_cache' );
		// Needed before PHP 8.1; deprecated from PHP 8.5.
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( $this->custom_status, [] );
	}
}
