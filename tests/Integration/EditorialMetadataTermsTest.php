<?php
/**
 * Editorial Metadata term loading and output integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use EF_Editorial_Metadata;
use EF_Editorial_Metadata_List_Table;
use ReflectionMethod;
use WP_Error;
use Yoast\WPTestUtils\WPIntegration\TestCase;

class EditorialMetadataTermsTest extends TestCase {

	/**
	 * Editorial Metadata module.
	 *
	 * @var EF_Editorial_Metadata
	 */
	private $module;

	/**
	 * Post type option before the test.
	 *
	 * @var mixed
	 */
	private $original_post_types;

	protected function setUp(): void {
		parent::setUp();

		global $edit_flow;
		$this->module              = $edit_flow->editorial_metadata;
		$this->original_post_types = $this->module->module->options->post_types ?? null;

		$this->module->module->options->post_types = array( 'post' => 'on' );
		$this->module->register_taxonomy();
		$this->reset_cache();
	}

	protected function tearDown(): void {
		$this->module->module->options->post_types = $this->original_post_types;
		$this->reset_cache();
		set_current_screen( 'front' );

		parent::tearDown();
	}

	/**
	 * Clear the module's term cache, as terms here are created without going through the module.
	 */
	private function reset_cache(): void {
		// Deleting a term that doesn't exist only resets the cache.
		$this->module->delete_editorial_metadata_term( 0 );
	}

	/**
	 * Create a term whose description encodes the given value.
	 *
	 * @param string $slug    Term slug.
	 * @param mixed  $encoded Value to encode in the description.
	 * @return int Term ID.
	 */
	private function create_term( string $slug, $encoded ): int {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy'    => EF_Editorial_Metadata::metadata_taxonomy,
				'name'        => 'Field ' . $slug,
				'slug'        => $slug,
				'description' => $this->module->get_encoded_description( $encoded ),
			)
		);
		$this->reset_cache();

		return $term_id;
	}

	/**
	 * Get the slugs of the loaded terms, in order.
	 *
	 * @return string[]
	 */
	private function get_slugs(): array {
		return array_values( wp_list_pluck( $this->module->get_editorial_metadata_terms(), 'slug' ) );
	}

	public function test_core_term_properties_come_from_the_term(): void {
		$term_id = $this->create_term(
			'own-values',
			array(
				'type'        => 'text',
				'viewable'    => true,
				'description' => 'A description',
				'name'        => 'Other <b>name</b>',
				'slug'        => 'other-slug',
				'term_id'     => 'other-id',
				'taxonomy'    => 'category',
				'extra'       => 'value',
			)
		);

		$term = $this->module->get_editorial_metadata_term_by( 'slug', 'own-values' );

		$this->assertIsObject( $term );
		$this->assertSame( $term_id, $term->term_id );
		$this->assertSame( 'Field own-values', $term->name );
		$this->assertSame( EF_Editorial_Metadata::metadata_taxonomy, $term->taxonomy );
		$this->assertSame( 'A description', $term->description );
		$this->assertSame( 'text', $term->type );
		$this->assertTrue( $term->viewable );
		$this->assertFalse( property_exists( $term, 'extra' ) );
	}

	/**
	 * @dataProvider data_unusable_descriptions
	 *
	 * @param mixed $encoded Value encoded in the description.
	 */
	public function test_term_without_supported_type_is_skipped( $encoded ): void {
		$this->create_term( 'unusable', $encoded );
		$this->create_term( 'usable', array( 'type' => 'text' ) );

		$this->assertSame( array( 'usable' ), $this->get_slugs() );
	}

	public function data_unusable_descriptions(): array {
		return array(
			'not an array'     => array( 'plain description' ),
			'no type'          => array( array( 'viewable' => true ) ),
			'empty type'       => array( array( 'type' => '' ) ),
			'unsupported type' => array( array( 'type' => 'a "quoted" <b>type</b>' ) ),
			'non-string type'  => array( array( 'type' => array( 'text' ) ) ),
			'numeric type'     => array( array( 'type' => 0 ) ),
		);
	}

	public function test_every_supported_type_is_loaded(): void {
		$types = array_keys( $this->module->get_supported_metadata_types() );
		foreach ( $types as $type ) {
			$this->create_term( 'type-' . $type, array( 'type' => $type ) );
		}

		$this->assertEqualsCanonicalizing(
			$types,
			array_values( wp_list_pluck( $this->module->get_editorial_metadata_terms(), 'type' ) )
		);
	}

	public function test_legacy_desc_is_used_as_the_description(): void {
		$this->create_term(
			'legacy',
			array(
				'type' => 'text',
				'desc' => 'Legacy description',
			)
		);

		$term = $this->module->get_editorial_metadata_term_by( 'slug', 'legacy' );

		$this->assertSame( 'Legacy description', $term->description );
		$this->assertFalse( property_exists( $term, 'desc' ) );
	}

	public function test_numeric_string_positions_are_respected(): void {
		$this->create_term(
			'second',
			array(
				'type'     => 'text',
				'position' => '10',
			)
		);
		$this->create_term(
			'first',
			array(
				'type'     => 'text',
				'position' => '2',
			)
		);
		$this->create_term( 'last', array( 'type' => 'text' ) );

		$this->assertSame( array( 'first', 'second', 'last' ), $this->get_slugs() );
		$this->assertSame( 2, $this->module->get_editorial_metadata_term_by( 'slug', 'first' )->position );
	}

	public function test_non_scalar_values_fall_back_to_defaults(): void {
		$this->create_term(
			'non-scalar',
			array(
				'type'        => 'text',
				'position'    => array( 3 ),
				'description' => array( 'text' ),
			)
		);

		$term = $this->module->get_editorial_metadata_term_by( 'slug', 'non-scalar' );

		$this->assertSame( 0, $term->position );
		$this->assertSame( '', $term->description );
		$this->assertFalse( $term->viewable );
	}

	public function test_rest_meta_is_only_registered_for_supported_types(): void {
		$this->create_term( 'rest-unsupported', array( 'type' => 'unsupported' ) );
		$this->create_term( 'rest-supported', array( 'type' => 'text' ) );

		$register = new ReflectionMethod( $this->module, 'register_metadata_for_rest_api' );
		// Needed before PHP 8.1; deprecated from PHP 8.5.
		if ( PHP_VERSION_ID < 80100 ) {
			$register->setAccessible( true );
		}
		$register->invoke( $this->module );

		$registered = get_registered_meta_keys( 'post', 'post' );
		unregister_post_meta( 'post', '_ef_editorial_meta_text_rest-supported' );
		unregister_post_meta( 'post', '_ef_editorial_meta_unsupported_rest-unsupported' );

		$this->assertArrayHasKey( '_ef_editorial_meta_text_rest-supported', $registered );
		$this->assertArrayNotHasKey( '_ef_editorial_meta_unsupported_rest-unsupported', $registered );
	}

	public function test_meta_box_outputs_supported_fields_only(): void {
		$this->create_term( 'box-unsupported', array( 'type' => 'a "quoted" <b>type</b>' ) );
		$this->create_term(
			'box-supported',
			array(
				'type' => 'text',
				'name' => 'Other <b>name</b>',
			)
		);

		ob_start();
		$this->module->display_meta_box( self::factory()->post->create_and_get() );
		$output = ob_get_clean();

		$this->assertStringContainsString( "<div class='ef_editorial_meta ef_editorial_meta_text'>", $output );
		$this->assertStringContainsString( 'Field box-supported', $output );
		$this->assertStringNotContainsString( 'box-unsupported', $output );
		$this->assertStringNotContainsString( '<b', $output );
	}

	public function test_posts_list_column_label_is_escaped(): void {
		$term_id = $this->create_term(
			'column',
			array(
				'type'     => 'text',
				'viewable' => true,
			)
		);
		// Store a name that core would have encoded on the way in.
		global $wpdb;
		$wpdb->update( $wpdb->terms, array( 'name' => 'Q&amp;A <b>column</b>' ), array( 'term_id' => $term_id ) );
		clean_term_cache( $term_id, EF_Editorial_Metadata::metadata_taxonomy );
		$this->reset_cache();

		set_current_screen( 'edit-post' );
		$columns = $this->module->filter_manage_posts_columns( array() );

		$this->assertSame(
			array( $this->module->module->slug . '-column' => 'Q&amp;A &lt;b&gt;column&lt;/b&gt;' ),
			$columns
		);
	}

	public function test_settings_table_outputs_integer_term_id(): void {
		set_current_screen( 'edit-post' );
		$table = new EF_Editorial_Metadata_List_Table();

		$output = $table->column_name(
			(object) array(
				'term_id'     => '12 <b>id</b>',
				'name'        => 'Field',
				'description' => '',
				'viewable'    => false,
			)
		);

		$this->assertStringContainsString( 'id="inline_12"', $output );
		$this->assertStringNotContainsString( '<b>', $output );
	}

	public function test_updating_a_term_that_is_not_loaded_returns_an_error(): void {
		$term_id = $this->create_term( 'update-unsupported', array( 'type' => 'unsupported' ) );

		$result = $this->module->update_editorial_metadata_term( $term_id, array( 'viewable' => true ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'term-missing', $result->get_error_code() );
	}
}
