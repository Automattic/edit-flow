<?php
/**
 * Editorial Metadata Posts list sorting integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use EF_Editorial_Metadata;
use Yoast\WPTestUtils\WPIntegration\TestCase;

class EditorialMetadataSortTest extends TestCase {

	/**
	 * Editorial Metadata module.
	 *
	 * @var EF_Editorial_Metadata
	 */
	private $module;

	/**
	 * Post IDs, from oldest to newest.
	 *
	 * @var int[]
	 */
	private $post_ids = array();

	protected function setUp(): void {
		parent::setUp();

		global $edit_flow;
		$this->module = $edit_flow->editorial_metadata;
		$this->module->register_taxonomy();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'edit-post' );
		$this->module->action_admin_init();

		foreach ( array( '2020-01-01', '2020-01-02', '2020-01-03' ) as $date ) {
			$this->post_ids[] = self::factory()->post->create( array( 'post_date' => "$date 12:00:00" ) );
		}
	}

	protected function tearDown(): void {
		// Deleting a term that doesn't exist only resets the module's term cache.
		$this->module->delete_editorial_metadata_term( 0 );
		set_current_screen( 'front' );

		parent::tearDown();
	}

	/**
	 * Create a field, with a value on the oldest and newest posts only.
	 *
	 * The oldest post has the higher value.
	 *
	 * @param string $slug     Field slug.
	 * @param string $type     Field type.
	 * @param bool   $viewable Whether the field is viewable.
	 */
	private function create_field( string $slug, string $type, bool $viewable ): void {
		$inserted = $this->module->insert_editorial_metadata_term(
			array(
				'name'     => "Field $slug",
				'slug'     => $slug,
				'type'     => $type,
				'viewable' => $viewable,
			)
		);
		$this->assertIsArray( $inserted );

		$term = $this->module->get_editorial_metadata_term_by( 'id', $inserted['term_id'] );
		$key  = $this->module->get_postmeta_key( $term );
		update_post_meta( $this->post_ids[0], $key, '2000' );
		update_post_meta( $this->post_ids[2], $key, '1000' );
	}

	/**
	 * Run the Posts list query.
	 *
	 * @param array $args Query arguments from the request.
	 * @return int[] IDs of the posts listed, in order.
	 */
	private function get_listed_ids( array $args = array() ): array {
		wp_edit_posts_query( array_merge( array( 'post_type' => 'post' ), $args ) );

		return wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
	}

	/**
	 * @dataProvider data_sortable_slugs
	 *
	 * @param string $slug    Field slug.
	 * @param string $request Field slug as received in the request.
	 */
	public function test_list_is_ordered_by_a_sortable_column( string $slug, string $request ): void {
		$this->create_field( $slug, 'date', true );

		$orderby = $this->module->module->slug . '-' . $request;

		$this->assertSame(
			array( $this->post_ids[2], $this->post_ids[0] ),
			$this->get_listed_ids(
				array(
					'orderby' => $orderby,
					'order'   => 'asc',
				)
			)
		);
		$this->assertSame(
			array( $this->post_ids[0], $this->post_ids[2] ),
			$this->get_listed_ids(
				array(
					'orderby' => $orderby,
					'order'   => 'desc',
				)
			)
		);
	}

	public function data_sortable_slugs(): array {
		return array(
			'plain slug'                           => array( 'due-date', 'due-date' ),
			'slug containing the module slug'      => array( 'editorial-metadata-date', 'editorial-metadata-date' ),
			'slug with percent-encoded characters' => array( sanitize_title( '日付' ), '日付' ),
		);
	}

	/**
	 * @dataProvider data_fields_without_a_sortable_column
	 *
	 * @param string $type     Field type.
	 * @param bool   $viewable Whether the field is viewable.
	 */
	public function test_list_keeps_its_default_order_for_other_fields( string $type, bool $viewable ): void {
		$this->create_field( 'other-field', $type, $viewable );

		$orderby = $this->module->module->slug . '-other-field';
		$this->assertArrayNotHasKey( $orderby, $this->module->filter_manage_posts_sortable_columns( array() ) );

		$default = $this->get_listed_ids();
		$this->assertSame( array_reverse( $this->post_ids ), $default );
		$this->assertSame( $default, $this->get_listed_ids( array( 'orderby' => $orderby ) ) );
	}

	public function data_fields_without_a_sortable_column(): array {
		return array(
			'date that is not viewable'   => array( 'date', false ),
			'number that is not viewable' => array( 'number', false ),
			'viewable number'             => array( 'number', true ),
		);
	}

	public function test_list_keeps_its_default_order_for_an_unknown_field(): void {
		$this->assertSame(
			array_reverse( $this->post_ids ),
			$this->get_listed_ids( array( 'orderby' => $this->module->module->slug . '-unknown' ) )
		);
	}

	public function test_list_accepts_multiple_orderby_values(): void {
		$this->assertSame(
			$this->post_ids,
			$this->get_listed_ids( array( 'orderby' => array( 'date' => 'ASC' ) ) )
		);
	}
}
