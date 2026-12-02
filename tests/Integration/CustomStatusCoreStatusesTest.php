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

		// Start from core's own status objects, as on a normal request.
		create_initial_post_types();
		$this->reset_module_cache();
		$this->custom_status->install();
	}

	protected function tearDown(): void {
		global $wp_post_statuses;
		$wp_post_statuses = $this->post_statuses; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the original value.

		$this->reset_module_cache();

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
