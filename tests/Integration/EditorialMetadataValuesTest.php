<?php
/**
 * Editorial Metadata value storage and display integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use EF_Editorial_Metadata;
use ReflectionMethod;
use WP_REST_Request;
use wp_xmlrpc_server;
use Yoast\WPTestUtils\WPIntegration\TestCase;

class EditorialMetadataValuesTest extends TestCase {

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

	/**
	 * User ID of the post's author.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Post ID.
	 *
	 * @var int
	 */
	private $post_id;

	public static function wpSetUpBeforeClass(): void {
		global $edit_flow;

		// The first REST request in a run caches the post statuses registered at the time, so
		// seed the default custom statuses rather than leave later classes without them.
		$edit_flow->custom_status->install();
		$edit_flow->custom_status->init();
	}

	protected function setUp(): void {
		parent::setUp();

		global $edit_flow;
		$this->module              = $edit_flow->editorial_metadata;
		$this->original_post_types = $this->module->module->options->post_types ?? null;

		$this->module->module->options->post_types = array( 'post' => 'on' );
		$this->module->register_taxonomy();

		foreach ( array( 'checkbox', 'date', 'number', 'user', 'text', 'paragraph' ) as $type ) {
			$this->module->insert_editorial_metadata_term(
				array(
					'name'     => "Value $type",
					'slug'     => "value-$type",
					'type'     => $type,
					'viewable' => true,
				)
			);
		}

		$this->user_id = self::factory()->user->create(
			array(
				'role'       => 'author',
				'user_login' => 'metadata-author',
				'user_pass'  => 'password',
			)
		);
		$this->post_id = self::factory()->post->create(
			array(
				'post_author' => $this->user_id,
				'post_status' => 'draft',
			)
		);
		wp_set_current_user( $this->user_id );
	}

	protected function tearDown(): void {
		$this->module->module->options->post_types = $this->original_post_types;
		// Deleting a term that doesn't exist only resets the module's term cache.
		$this->module->delete_editorial_metadata_term( 0 );
		$_POST = array();

		parent::tearDown();
	}

	/**
	 * Register the fields as post meta. Values stored before this is called are stored as given.
	 */
	private function register_meta(): void {
		$register = new ReflectionMethod( $this->module, 'register_metadata_for_rest_api' );
		// Needed before PHP 8.1; deprecated from PHP 8.5.
		if ( PHP_VERSION_ID < 80100 ) {
			$register->setAccessible( true );
		}
		$register->invoke( $this->module );
	}

	/**
	 * Get the post meta key for the field of the given type.
	 *
	 * @param string $type Field type.
	 */
	private function key( string $type ): string {
		return "_ef_editorial_meta_{$type}_value-{$type}";
	}

	/**
	 * Get the stored value for the field of the given type.
	 *
	 * @param string $type Field type.
	 * @return mixed
	 */
	private function stored( string $type ) {
		return get_post_meta( $this->post_id, $this->key( $type ), true );
	}

	/**
	 * @dataProvider data_values
	 *
	 * @param string $type     Field type.
	 * @param mixed  $value    Value to store.
	 * @param string $expected Expected stored value.
	 */
	public function test_value_is_stored_to_suit_its_type( string $type, $value, string $expected ): void {
		$this->register_meta();

		update_post_meta( $this->post_id, $this->key( $type ), $value );

		$this->assertSame( $expected, $this->stored( $type ) );
	}

	/**
	 * @return array<string, array{0: string, 1: mixed, 2: string}>
	 */
	public function data_values(): array {
		return array(
			'date: timestamp'              => array( 'date', 1546390800, '1546390800' ),
			'date: timestamp string'       => array( 'date', '1546390800', '1546390800' ),
			'date: before 1970'            => array( 'date', -86400, '-86400' ),
			'date: epoch'                  => array( 'date', '0', '0' ),
			'date: end of year 9999'       => array( 'date', '253402300799', '253402300799' ),
			'date: after year 9999'        => array( 'date', '253402300800', '' ),
			'date: before year 0'          => array( 'date', '-62167219201', '' ),
			'date: blank'                  => array( 'date', '', '' ),
			'date: unparsed'               => array( 'date', false, '' ),
			'date: text'                   => array( 'date', 'abc', '' ),
			'date: formatted date'         => array( 'date', '2019-01-02', '' ),
			'date: exponent'               => array( 'date', '9e99', '' ),
			'date: array'                  => array( 'date', array( '1546390800' ), '' ),
			'number: integer'              => array( 'number', 500, '500' ),
			'number: integer string'       => array( 'number', '500', '500' ),
			'number: negative'             => array( 'number', '-5', '-5' ),
			'number: zero'                 => array( 'number', '0', '0' ),
			'number: with unit'            => array( 'number', '500 words', '500' ),
			'number: blank'                => array( 'number', '', '' ),
			'number: array'                => array( 'number', array( '5' ), '' ),
			'checkbox: checked'            => array( 'checkbox', '1', '1' ),
			'checkbox: unchecked'          => array( 'checkbox', '', '' ),
			'checkbox: calendar unchecked' => array( 'checkbox', '0', '0' ),
			'checkbox: true'               => array( 'checkbox', true, '1' ),
			'checkbox: text'               => array( 'checkbox', 'abc', '1' ),
			'user: none selected'          => array( 'user', '0', '' ),
			'user: blank'                  => array( 'user', '', '' ),
			'user: unknown'                => array( 'user', '99999999', '' ),
			'user: text'                   => array( 'user', 'abc', '' ),
			'text: unchanged'              => array( 'text', 'abc', 'abc' ),
			'paragraph: keeps line breaks' => array( 'paragraph', "one\ntwo", "one\ntwo" ),
		);
	}

	public function test_existing_user_is_stored(): void {
		$this->register_meta();

		update_post_meta( $this->post_id, $this->key( 'user' ), (string) $this->user_id );

		$this->assertSame( (string) $this->user_id, $this->stored( 'user' ) );
	}

	public function test_rest_update_stores_values_to_suit_their_type(): void {
		$this->register_meta();

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $this->post_id );
		$request->set_param(
			'meta',
			array(
				$this->key( 'date' )     => 'abc',
				$this->key( 'number' )   => '500',
				$this->key( 'checkbox' ) => '1',
				$this->key( 'user' )     => (string) $this->user_id,
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$meta     = $response->get_data()['meta'];

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '', $meta[ $this->key( 'date' ) ] );
		$this->assertSame( '500', $meta[ $this->key( 'number' ) ] );
		$this->assertSame( '1', $meta[ $this->key( 'checkbox' ) ] );
		$this->assertSame( (string) $this->user_id, $meta[ $this->key( 'user' ) ] );
		$this->assertSame( '', $this->stored( 'date' ) );
	}

	public function test_rest_update_stores_a_timestamp_and_can_clear_it(): void {
		$this->register_meta();

		foreach ( array( '-86400', '1546390800', '1546390800', '' ) as $value ) {
			$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $this->post_id );
			$request->set_param( 'meta', array( $this->key( 'date' ) => $value ) );
			$response = rest_get_server()->dispatch( $request );

			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( $value, $response->get_data()['meta'][ $this->key( 'date' ) ] );
		}
	}

	public function test_xmlrpc_edit_stores_a_blank_for_a_date_that_is_not_a_timestamp(): void {
		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
		add_filter( 'xmlrpc_enabled', '__return_true' );
		$this->register_meta();

		$server = new wp_xmlrpc_server();
		$result = $server->wp_editPost(
			array(
				1,
				'metadata-author',
				'password',
				$this->post_id,
				array(
					'custom_fields' => array(
						array(
							'key'   => $this->key( 'date' ),
							'value' => 'abc',
						),
						array(
							'key'   => $this->key( 'number' ),
							'value' => '500',
						),
					),
				),
			)
		);

		$this->assertTrue( $result );
		$this->assertTrue( metadata_exists( 'post', $this->post_id, $this->key( 'date' ) ) );
		$this->assertSame( '', $this->stored( 'date' ) );
		$this->assertSame( '500', $this->stored( 'number' ) );
	}

	public function test_classic_save_keeps_a_date_before_1970(): void {
		$this->register_meta();
		$key = $this->key( 'date' );

		$_POST = array(
			EF_Editorial_Metadata::metadata_taxonomy . '_nonce' => wp_create_nonce( 'ef-save-metabox' ),
			$key             => 'Dec 31 1969',
			$key . '_hidden' => '1969-12-31 00:00',
		);
		$this->module->save_meta_box( $this->post_id, get_post( $this->post_id ) );

		$this->assertSame( '-86400', $this->stored( 'date' ) );
	}

	/**
	 * @dataProvider data_dates_that_cannot_be_displayed
	 *
	 * @param mixed $value Stored value.
	 */
	public function test_stored_date_that_cannot_be_displayed_is_shown_as_blank( $value ): void {
		add_post_meta( $this->post_id, $this->key( 'date' ), $value );

		ob_start();
		$this->module->action_manage_posts_custom_column( 'editorial-metadata-value-date', $this->post_id );
		$this->assertSame( '', ob_get_clean(), 'Posts list' );

		$fields = $this->module->filter_calendar_item_fields( array(), $this->post_id );
		$this->assertSame( '', $fields['editorial-metadata-value-date']['value'], 'Calendar' );

		$this->assertSame(
			'',
			$this->module->filter_story_budget_term_column_values( 'editorial_metadata_value_date', get_post( $this->post_id ), null ),
			'Story budget'
		);

		ob_start();
		$this->module->display_meta_box( get_post( $this->post_id ) );
		$this->assertStringContainsString(
			'id="' . $this->key( 'date' ) . '_hidden" name="' . $this->key( 'date' ) . '_hidden" value=""',
			ob_get_clean(),
			'Meta box'
		);
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public function data_dates_that_cannot_be_displayed(): array {
		return array(
			'text'            => array( 'abc' ),
			'formatted date'  => array( '2019-01-02' ),
			'exponent'        => array( '9e99' ),
			'after year 9999' => array( '253402300800' ),
			'array'           => array( array( '1546390800' ) ),
		);
	}

	/**
	 * @dataProvider data_dates_that_can_be_displayed
	 *
	 * @param string $value    Stored value.
	 * @param string $expected Expected output.
	 */
	public function test_stored_timestamp_is_displayed( string $value, string $expected ): void {
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );
		add_post_meta( $this->post_id, $this->key( 'date' ), $value );

		$fields = $this->module->filter_calendar_item_fields( array(), $this->post_id );

		$this->assertSame( $expected, $fields['editorial-metadata-value-date']['value'] );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function data_dates_that_can_be_displayed(): array {
		return array(
			'with time'   => array( '1546390800', '2019-01-02 at 01:00' ),
			'all day'     => array( '1546387200', '2019-01-02' ),
			'before 1970' => array( '-86400', '1969-12-31' ),
			'fraction'    => array( '1546387200.5', '2019-01-02' ),
		);
	}
}
