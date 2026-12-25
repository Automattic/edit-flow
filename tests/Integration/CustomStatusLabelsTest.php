<?php
/**
 * Tests for the fields of a custom status and how its name is displayed.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use EF_Custom_Status;
use EF_Custom_Status_List_Table;
use WP_Posts_List_Table;
use WP_REST_Request;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Test that custom status fields come from the term, and that names are displayed as plain text.
 *
 * @covers EF_Custom_Status::get_custom_statuses
 * @covers EF_Custom_Status::register_custom_statuses
 * @covers EF_Custom_Status::add_status_to_post_states
 * @covers EF_Custom_Status_List_Table::column_name
 */
class CustomStatusLabelsTest extends TestCase {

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

		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-posts-list-table.php';

		global $edit_flow, $wp_post_statuses;
		$this->custom_status = $edit_flow->custom_status;
		$this->post_statuses = $wp_post_statuses;

		$this->reset_module_cache();
		$this->custom_status->install();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	protected function tearDown(): void {
		global $wp_post_statuses;
		$wp_post_statuses = $this->post_statuses; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the original value.

		$this->reset_module_cache();
		unset( $GLOBALS['avail_post_stati'], $GLOBALS['current_screen'] );

		parent::tearDown();
	}

	/**
	 * Term fields come from the term, not from its encoded description.
	 */
	public function test_term_fields_come_from_the_term(): void {
		$term_id = $this->create_status(
			'Stored Status',
			[
				'description' => 'Stored description',
				'position'    => 42,
				'term_id'     => 999999,
				'name'        => 'Other name',
				'slug'        => 'other-slug',
				'taxonomy'    => 'category',
				'extra'       => 'value',
			]
		);

		$status = $this->custom_status->get_custom_status_by( 'id', $term_id );

		$this->assertIsObject( $status );
		$this->assertSame( $term_id, $status->term_id );
		$this->assertSame( 'Stored Status', $status->name );
		$this->assertSame( 'stored-status', $status->slug );
		$this->assertSame( EF_Custom_Status::taxonomy_key, $status->taxonomy );
		$this->assertObjectNotHasProperty( 'extra', $status );
		$this->assertSame( 'Stored description', $status->description );
		$this->assertSame( 42, $status->position );
		$this->assertFalse( $this->custom_status->get_custom_status_by( 'slug', 'other-slug' ) );
	}

	/**
	 * The description is always a string and the position an integer, when there is one.
	 *
	 * @dataProvider data_stored_values
	 *
	 * @param array     $stored      Stored data.
	 * @param string    $description Expected description.
	 * @param int|false $position    Expected position.
	 */
	public function test_description_and_position_types( array $stored, string $description, $position ): void {
		$term_id = $this->create_status( 'Stored Status', $stored );
		$status  = $this->custom_status->get_custom_status_by( 'id', $term_id );

		$this->assertSame( $description, $status->description );
		$this->assertSame( $position, $status->position );
	}

	/**
	 * Data provider for test_description_and_position_types().
	 *
	 * @return array[]
	 */
	public static function data_stored_values(): array {
		return [
			'expected types'          => [
				[
					'description' => 'Text',
					'position'    => 42,
				],
				'Text',
				42,
			],
			'numeric string position' => [
				[
					'description' => 'Text',
					'position'    => '42',
				],
				'Text',
				42,
			],
			'text position'           => [
				[
					'description' => 'Text',
					'position'    => 'first',
				],
				'Text',
				false,
			],
			'arrays'                  => [
				[
					'description' => [ 'Text' ],
					'position'    => [ 42 ],
				],
				'',
				false,
			],
			'missing'                 => [ [], '', false ],
		];
	}

	/**
	 * A status whose description was never encoded keeps that description.
	 */
	public function test_plain_description_is_kept(): void {
		$term_id = self::factory()->term->create(
			[
				'taxonomy'    => EF_Custom_Status::taxonomy_key,
				'name'        => 'Plain Status',
				'description' => 'Plain description.',
			]
		);
		$this->reset_module_cache();

		$status = $this->custom_status->get_custom_status_by( 'id', $term_id );

		$this->assertSame( 'Plain description.', $status->description );
		$this->assertFalse( $status->position );
	}

	/**
	 * A status name is displayed as text wherever it is printed.
	 *
	 * @dataProvider data_names
	 *
	 * @param string $name    Name to add the status with.
	 * @param string $label   Expected registered label.
	 * @param string $html    Expected HTML for the name.
	 * @param bool   $in_term Whether to store the name in the term row as it is.
	 */
	public function test_name_is_displayed_as_text( string $name, string $label, string $html, bool $in_term ): void {
		global $wpdb;

		$term_id = $this->create_status( $in_term ? 'Example' : $name, [ 'position' => 42 ], 'example' );
		if ( $in_term ) {
			$wpdb->update( $wpdb->terms, [ 'name' => $name ], [ 'term_id' => $term_id ] );
			clean_term_cache( $term_id, EF_Custom_Status::taxonomy_key );
			$this->reset_module_cache();
		}
		$this->custom_status->register_custom_statuses();

		$registered = get_post_status_object( 'example' )->label;
		$this->assertSame( $label, $registered );
		// The story budget and calendar escape the label on output.
		$this->assertSame( $html, esc_html( $registered ) );

		$post = self::factory()->post->create_and_get( [ 'post_status' => 'example' ] );

		$this->assertStringContainsString( $html . " <span class='count'>(1)</span></a>", $this->render_status_links() );
		$this->assertSame( " &mdash; <span class='post-state'>" . $html . '</span>', _post_states( $post, false ) );
		$this->assertSame( $label, $this->get_rest_name() );
		$this->assertStringContainsString( '<div class="name">' . $html . '</div>', $this->render_name_column( $term_id ) );
	}

	/**
	 * Data provider for test_name_is_displayed_as_text().
	 *
	 * @return array[]
	 */
	public static function data_names(): array {
		return [
			'plain'                   => [ 'Ready', 'Ready', 'Ready', false ],
			'ampersand'               => [ 'Q&A', 'Q&amp;A', 'Q&amp;A', false ],
			'ampersand, stored as is' => [ 'Q&A', 'Q&amp;A', 'Q&amp;A', true ],
			'quote'                   => [ "Editor's desk", "Editor's desk", 'Editor&#039;s desk', false ],
			'percent sign'            => [ '50% done', '50% done', '50% done', false ],
			'percent placeholder'     => [ 'Done %d of %s', 'Done %d of %s', 'Done %d of %s', false ],
			'markup, stored as is'    => [ '<b>Ready</b>', '&lt;b&gt;Ready&lt;/b&gt;', '&lt;b&gt;Ready&lt;/b&gt;', true ],
		];
	}

	/**
	 * The post state is escaped for statuses registered elsewhere too.
	 */
	public function test_post_state_label_is_text(): void {
		register_post_status(
			'example',
			[
				'label'     => 'This & <b>that</b>',
				'protected' => true,
			]
		);
		$post = self::factory()->post->create_and_get( [ 'post_status' => 'example' ] );

		$states = $this->custom_status->add_status_to_post_states( [], $post );

		$this->assertSame( [ 'example' => 'This &amp; &lt;b&gt;that&lt;/b&gt;' ], $states );
	}

	/**
	 * Every link in the Custom Statuses table's name column is escaped for HTML.
	 */
	public function test_name_column_links_are_escaped(): void {
		$term_id = $this->create_status( 'Example', [ 'position' => 42 ] );

		preg_match_all( '/href=["\']([^"\']*)["\']/', $this->render_name_column( $term_id ), $matches );
		$links = array_values( array_diff( $matches[1], [ '#' ] ) );

		// Name, Edit, Make Default and Delete.
		$this->assertCount( 4, $links );
		foreach ( $links as $link ) {
			$this->assertSame( esc_url( $link ), $link );
			$this->assertStringContainsString( '&#038;term-id=' . $term_id, $link );
		}
	}

	/**
	 * Create a status term whose description holds the given encoded data.
	 *
	 * @param string $name Status name.
	 * @param array  $data Data to encode into the term description.
	 * @param string $slug Optional. Status slug.
	 * @return int Term ID.
	 */
	private function create_status( string $name, array $data, string $slug = '' ): int {
		$term_id = self::factory()->term->create(
			[
				'taxonomy'    => EF_Custom_Status::taxonomy_key,
				'name'        => $name,
				'slug'        => $slug,
				'description' => $this->custom_status->get_encoded_description( $data ),
			]
		);
		$this->reset_module_cache();

		return $term_id;
	}

	/**
	 * Render the status links above the Posts list table.
	 *
	 * @return string HTML.
	 */
	private function render_status_links(): string {
		global $avail_post_stati;
		$avail_post_stati = get_post_stati(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Set by wp_edit_posts_query() on the Posts screen.

		set_current_screen( 'edit-post' );
		$list_table = new WP_Posts_List_Table( [ 'screen' => 'edit-post' ] );

		ob_start();
		$list_table->views();
		return ob_get_clean();
	}

	/**
	 * Get the status name from core's REST route.
	 *
	 * @return string Name.
	 */
	private function get_rest_name(): string {
		return rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/statuses/example' ) )->get_data()['name'];
	}

	/**
	 * Render the Custom Statuses table's name column for a status.
	 *
	 * @param int $term_id Term ID.
	 * @return string HTML.
	 */
	private function render_name_column( int $term_id ): string {
		set_current_screen( 'edit-flow_page_ef-custom-status-settings' );
		$list_table = new EF_Custom_Status_List_Table();
		$list_table->prepare_items();

		return $list_table->column_name( $this->custom_status->get_custom_status_by( 'id', $term_id ) );
	}

	/**
	 * Reset the module's internal cache.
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
