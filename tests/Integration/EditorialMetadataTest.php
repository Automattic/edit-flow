<?php
/**
 * Editorial Metadata integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use EF_Editorial_Metadata;
use Yoast\WPTestUtils\WPIntegration\TestCase;

class EditorialMetadataTest extends TestCase {

	protected static $admin_user_id;
	protected static $EF_Editorial_Metadata;

	public static function wpSetUpBeforeClass( $factory ) {
		global $edit_flow;

		self::$admin_user_id = $factory->user->create( array( 'role' => 'administrator' ) );

		$edit_flow->editorial_metadata->install();
		$edit_flow->editorial_metadata->init();
	}

	public static function wpTearDownAfterClass() {
		self::delete_user( self::$admin_user_id );
	}

	protected function tearDown(): void {
		// The REST server and post type controllers keep the post statuses that were registered
		// when they were created, so don't pass these ones on to other test classes.
		$GLOBALS['wp_rest_server'] = null;
		foreach ( get_post_types( array(), 'objects' ) as $post_type ) {
			$post_type->rest_controller = null;
		}

		parent::tearDown();
	}

	/**
	 * Test that editorial metadata for date is saved
	 */
	function test_save_metabox_with_date() {
		global $edit_flow;

		wp_set_current_user( self::$admin_user_id );
		$_POST[ EF_Editorial_Metadata::metadata_taxonomy . '_nonce' ] = wp_create_nonce( 'ef-save-metabox' );
		$first_draft_date_term                                        = $edit_flow->editorial_metadata->get_editorial_metadata_term_by( 'slug', 'first-draft-date' );
		$ef_first_draft_date_key                                      = $edit_flow->editorial_metadata->get_postmeta_key( $first_draft_date_term );

		$_POST[ $ef_first_draft_date_key ] = '2019-01-02 01:00:00';

		$post = array(
			'post_author'   => self::$admin_user_id,
			'post_status'   => 'publish',
			'post_content'  => rand_str(),
			'post_title'    => rand_str(),
			'post_date_gmt' => '2016-04-29 12:00:00',
		);

		$id = wp_insert_post( $post );

		$first_draft_date_value = $edit_flow->editorial_metadata->get_postmeta_value( $first_draft_date_term, $id );
		$this->assertEquals( '1546390800', $first_draft_date_value );
	}

	/**
	 * Test that editorial metadata for date is saved
	 */
	function test_save_metabox_with_empty_date() {
		global $edit_flow;

		wp_set_current_user( self::$admin_user_id );
		$_POST[ EF_Editorial_Metadata::metadata_taxonomy . '_nonce' ] = wp_create_nonce( 'ef-save-metabox' );
		$first_draft_date_term                                        = $edit_flow->editorial_metadata->get_editorial_metadata_term_by( 'slug', 'first-draft-date' );
		$ef_first_draft_date_key                                      = $edit_flow->editorial_metadata->get_postmeta_key( $first_draft_date_term );

		$_POST[ $ef_first_draft_date_key ] = '';

		$post = array(
			'post_author'   => self::$admin_user_id,
			'post_status'   => 'publish',
			'post_content'  => rand_str(),
			'post_title'    => rand_str(),
			'post_date_gmt' => '2016-04-29 12:00:00',
		);

		$id = wp_insert_post( $post );

		$first_draft_date_value = $edit_flow->editorial_metadata->get_postmeta_value( $first_draft_date_term, $id );
		$this->assertEmpty( $first_draft_date_value );
	}

	/**
	 * Test that editorial metadata for date is saved
	 */
	function test_save_metabox_with_invalid_date() {
		global $edit_flow;

		wp_set_current_user( self::$admin_user_id );
		$_POST[ EF_Editorial_Metadata::metadata_taxonomy . '_nonce' ] = wp_create_nonce( 'ef-save-metabox' );
		$first_draft_date_term                                        = $edit_flow->editorial_metadata->get_editorial_metadata_term_by( 'slug', 'first-draft-date' );
		$ef_first_draft_date_key                                      = $edit_flow->editorial_metadata->get_postmeta_key( $first_draft_date_term );

		$_POST[ $ef_first_draft_date_key ] = 'Not a date';

		$post = array(
			'post_author'   => self::$admin_user_id,
			'post_status'   => 'publish',
			'post_content'  => rand_str(),
			'post_title'    => rand_str(),
			'post_date_gmt' => '2016-04-29 12:00:00',
		);

		$id = wp_insert_post( $post );

		$first_draft_date_value = $edit_flow->editorial_metadata->get_postmeta_value( $first_draft_date_term, $id );
		$this->assertEmpty( $first_draft_date_value );
	}

	/**
	 * A stored "location" value must not be able to break out of the Google Maps
	 * link's href attribute and inject an event handler.
	 */
	function test_location_field_metabox_output_is_escaped() {
		global $edit_flow;

		wp_set_current_user( self::$admin_user_id );

		// The "location" field type is not part of the default install, so create one.
		$edit_flow->editorial_metadata->insert_editorial_metadata_term(
			array(
				'name' => 'Test Location',
				'slug' => 'test-location',
				'type' => 'location',
			)
		);
		$location_term = $edit_flow->editorial_metadata->get_editorial_metadata_term_by( 'slug', 'test-location' );
		$location_key  = $edit_flow->editorial_metadata->get_postmeta_key( $location_term );

		$post_id = wp_insert_post(
			array(
				'post_author'  => self::$admin_user_id,
				'post_status'  => 'draft',
				'post_title'   => rand_str(),
				'post_content' => rand_str(),
			)
		);

		// Attribute-injection payload: it contains no tags, so wp_strip_all_tags()/
		// sanitize_text_field() leave it intact - the defence must be at output.
		$payload = 'x onmouseover=alert(document.domain) y=';
		update_post_meta( $post_id, $location_key, $payload );

		ob_start();
		$edit_flow->editorial_metadata->display_meta_box( get_post( $post_id ) );
		$output = ob_get_clean();

		// The Google Maps link must use a single, properly quoted https href.
		$this->assertStringContainsString( 'href="https://maps.google.com', $output );
		// The old unquoted href that allowed the breakout must be gone.
		$this->assertStringNotContainsString( 'href=http://maps.google.com', $output );

		// No event-handler attribute may be injected into the anchor's opening tag.
		$anchor_start = strpos( $output, '<a href="https://maps.google.com' );
		$this->assertNotFalse( $anchor_start, 'Expected the Google Maps anchor in the metabox output.' );
		$opening_tag = substr( $output, $anchor_start, strpos( $output, '>', $anchor_start ) - $anchor_start + 1 );
		$this->assertStringNotContainsString( 'onmouseover=', $opening_tag );
	}

	/**
	 * Editorial metadata registered for the REST API must carry a sanitize_callback
	 * so the Gutenberg/REST write path cannot store unsanitised values.
	 */
	function test_rest_meta_registers_a_sanitize_callback() {
		global $edit_flow;

		$em = $edit_flow->editorial_metadata;

		// Ensure the module reports a post type so REST meta is registered for it.
		if ( ! isset( $em->module->options ) || ! is_object( $em->module->options ) ) {
			$em->module->options = new \stdClass();
		}
		$em->module->options->post_types = array( 'post' => 'on' );

		// Invoke the production registration routine (private; runs at init in normal use).
		$register = new \ReflectionMethod( $em, 'register_metadata_for_rest_api' );
		// Needed before PHP 8.1; deprecated from PHP 8.5.
		if ( PHP_VERSION_ID < 80100 ) {
			$register->setAccessible( true );
		}
		$register->invoke( $em );

		$registered = get_registered_meta_keys( 'post', 'post' );

		$paragraph_term = $em->get_editorial_metadata_term_by( 'slug', 'assignment' ); // type: paragraph.
		$number_term    = $em->get_editorial_metadata_term_by( 'slug', 'word-count' );  // type: number.
		$paragraph_key  = $em->get_postmeta_key( $paragraph_term );
		$number_key     = $em->get_postmeta_key( $number_term );

		$this->assertArrayHasKey( $paragraph_key, $registered, 'Paragraph editorial-metadata key should be registered for REST.' );
		$this->assertArrayHasKey( $number_key, $registered, 'Number editorial-metadata key should be registered for REST.' );

		// Every write path must sanitise; paragraphs keep line breaks, other types are single-line.
		$this->assertSame( 'sanitize_textarea_field', $registered[ $paragraph_key ]['sanitize_callback'] );
		$this->assertIsCallable( $registered[ $number_key ]['sanitize_callback'] );
	}

	/**
	 * Editorial metadata must not leak to unauthorised REST readers.
	 *
	 * Registering show_in_rest lets Gutenberg save the fields, but it also exposes the values
	 * on read to anyone who can read the post, and a published post is public. A
	 * rest_prepare_{post_type} filter strips the fields for readers who cannot edit the post,
	 * while editors still receive them so the block editor keeps working.
	 */
	function test_rest_read_hides_editorial_metadata_from_unauthorised_users() {
		global $edit_flow;

		$em = $edit_flow->editorial_metadata;

		// Ensure the module reports a post type so REST meta and the read filter apply to it.
		if ( ! isset( $em->module->options ) || ! is_object( $em->module->options ) ) {
			$em->module->options = new \stdClass();
		}
		$em->module->options->post_types = array( 'post' => 'on' );

		// Register the write-path meta (show_in_rest) and the read-path filter, as they run at init.
		$register = new \ReflectionMethod( $em, 'register_metadata_for_rest_api' );
		// Needed before PHP 8.1; deprecated from PHP 8.5.
		if ( PHP_VERSION_ID < 80100 ) {
			$register->setAccessible( true );
		}
		$register->invoke( $em );
		$em->register_rest_api_filters();

		$term     = $em->get_editorial_metadata_term_by( 'slug', 'assignment' ); // type: paragraph.
		$meta_key = $em->get_postmeta_key( $term );
		$secret   = 'Source is Jane Roe, mobile 07700 900123.';

		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_author' => self::$admin_user_id,
				'post_title'  => 'Public story',
			)
		);
		update_post_meta( $post_id, $meta_key, $secret );

		// Anonymous read must not expose the field.
		wp_set_current_user( 0 );
		$request  = new \WP_REST_Request( 'GET', sprintf( '/wp/v2/posts/%d', $post_id ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'Published post should be readable.' );
		$this->assertArrayNotHasKey( $meta_key, $data['meta'], 'Editorial metadata must not be exposed to anonymous readers.' );

		// An editor must still receive the field so the block editor keeps working.
		wp_set_current_user( self::$admin_user_id );
		$request  = new \WP_REST_Request( 'GET', sprintf( '/wp/v2/posts/%d', $post_id ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayHasKey( $meta_key, $data['meta'], 'Editors must still receive editorial metadata over REST.' );
		$this->assertSame( $secret, $data['meta'][ $meta_key ], 'Editors must receive the stored editorial metadata value.' );
	}

	/**
	 * Renaming a term to a name already used by ANOTHER term must report a conflict. This guards
	 * the strict term_exists() comparison so it keeps detecting genuine name collisions.
	 */
	public function test_edit_term_rename_to_other_existing_name_reports_conflict() {
		global $edit_flow;
		wp_set_current_user( self::$admin_user_id );

		$edit_flow->editorial_metadata->insert_editorial_metadata_term( array(
			'name' => 'Alpha EM',
			'type' => 'text',
		) );
		$beta = $edit_flow->editorial_metadata->insert_editorial_metadata_term( array(
			'name' => 'Beta EM',
			'type' => 'text',
		) );

		$_GET['page']      = $edit_flow->editorial_metadata->module->settings_slug;
		$_GET['action']    = 'edit-term';
		$_GET['term-id']   = $beta['term_id'];
		$_POST['submit']   = 'Submit';
		$_POST['_wpnonce'] = wp_create_nonce( 'editorial-metadata-edit-nonce' );
		$_POST['name']     = 'Alpha EM';

		$edit_flow->settings->form_errors = array();
		$edit_flow->editorial_metadata->handle_edit_editorial_metadata();

		$this->assertArrayHasKey( 'name', $edit_flow->settings->form_errors, "Renaming to another term's name should report a conflict." );
	}

	/**
	 * Renaming a term to its OWN current name must NOT report a conflict: term_exists() returns
	 * the term itself. This locks the self-rename behaviour of the conflict check — in particular
	 * it would fail if the comparison were tightened to a strict !== without int-casting
	 * term_exists()'s numeric-string return against the integer term_id.
	 */
	public function test_edit_term_rename_to_same_name_is_allowed() {
		global $edit_flow;
		wp_set_current_user( self::$admin_user_id );

		$gamma = $edit_flow->editorial_metadata->insert_editorial_metadata_term( array(
			'name' => 'Gamma EM',
			'type' => 'text',
		) );

		$_GET['page']      = $edit_flow->editorial_metadata->module->settings_slug;
		$_GET['action']    = 'edit-term';
		$_GET['term-id']   = $gamma['term_id'];
		$_POST['submit']   = 'Submit';
		$_POST['_wpnonce'] = wp_create_nonce( 'editorial-metadata-edit-nonce' );
		$_POST['name']     = 'Gamma EM';

		$edit_flow->settings->form_errors = array();

		// The no-conflict path ends in wp_redirect(); exit — intercept the redirect so the test
		// process survives and we can assert no conflict was recorded.
		$redirected = false;
		$catch      = function () use ( &$redirected ) {
			$redirected = true;
			throw new \RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $catch );

		try {
			$edit_flow->editorial_metadata->handle_edit_editorial_metadata();
		} catch ( \Throwable $e ) {
			unset( $e );
		} finally {
			remove_filter( 'wp_redirect', $catch );
		}

		$this->assertTrue( $redirected, 'A self-rename should pass validation and reach the redirect.' );
		$this->assertArrayNotHasKey( 'name', $edit_flow->settings->form_errors, 'A self-rename must not report a name conflict.' );
	}

	/**
	 * Create a checkbox field and four posts: one checked, one with '', one with '0' and one with no value.
	 *
	 * @param bool   $viewable Whether the field is viewable.
	 * @param string $name     Field name.
	 * @return array Field slug and post IDs keyed by 'set', 'empty', 'zero' and 'missing'.
	 */
	private function create_filter_fixtures( $viewable, $name = 'Filter EM' ) {
		global $edit_flow;

		$term_ids = $edit_flow->editorial_metadata->insert_editorial_metadata_term( array(
			'name'     => $name,
			'type'     => 'checkbox',
			'viewable' => $viewable,
		) );
		$term     = $edit_flow->editorial_metadata->get_editorial_metadata_term_by( 'id', $term_ids['term_id'] );
		$key      = $edit_flow->editorial_metadata->get_postmeta_key( $term );
		$values   = array(
			'set'     => '1',
			'empty'   => '',
			'zero'    => '0',
			'missing' => null,
		);

		$posts = array();
		foreach ( $values as $state => $value ) {
			$posts[ $state ] = self::factory()->post->create();
			if ( null !== $value ) {
				add_post_meta( $posts[ $state ], $key, $value );
			}
		}

		return array( $term->slug, $posts );
	}

	/**
	 * Run a callback as if on the Manage Posts screen with the editorial metadata filter set.
	 *
	 * @param string   $term_slug Field slug as PHP decodes it from the URL.
	 * @param callable $callback  Code to run on the screen.
	 * @return mixed What the callback returns.
	 */
	private function on_manage_posts_screen( $term_slug, $callback ) {
		global $pagenow;

		$_GET[ EF_Editorial_Metadata::FILTER_QUERY_VAR ] = $term_slug;

		$old_pagenow = $pagenow;
		$pagenow     = 'edit.php';
		set_current_screen( 'edit-post' );

		try {
			return $callback();
		} finally {
			$pagenow = $old_pagenow;
			set_current_screen( 'front' );
		}
	}

	/**
	 * Run the Manage Posts main query with the editorial metadata filter set.
	 *
	 * @param string $term_slug  Field slug as PHP decodes it from the URL.
	 * @param array  $extra_args Extra query args.
	 * @return int[] Post IDs found.
	 */
	private function run_manage_posts_query( $term_slug, $extra_args = array() ) {
		global $edit_flow;

		$edit_flow->editorial_metadata->action_admin_init();

		return $this->on_manage_posts_screen( $term_slug, function () use ( $extra_args ) {
			$GLOBALS['wp_the_query'] = new \WP_Query();
			$GLOBALS['wp_query']     = $GLOBALS['wp_the_query'];
			$ids                     = $GLOBALS['wp_query']->query( array_merge( array(
				'post_type'      => 'post',
				'fields'         => 'ids',
				'posts_per_page' => 10,
			), $extra_args ) );

			return array_map( 'intval', $ids );
		} );
	}

	/**
	 * Filtering by a field returns only posts where it has a non-empty value.
	 */
	public function test_filter_posts_by_metadata_returns_only_posts_with_a_value() {
		wp_set_current_user( self::$admin_user_id );
		list( $slug, $posts ) = $this->create_filter_fixtures( true );

		$ids = $this->run_manage_posts_query( $slug );

		$this->assertSame( array( $posts['set'] ), $ids );
	}

	/**
	 * Fields with a non-ASCII name get a percent-encoded slug, which must still match.
	 */
	public function test_filter_posts_by_metadata_with_non_ascii_slug() {
		wp_set_current_user( self::$admin_user_id );
		list( $slug, $posts ) = $this->create_filter_fixtures( true, '写真' );

		$ids = $this->run_manage_posts_query( urldecode( $slug ) );

		$this->assertSame( array( $posts['set'] ), $ids );
	}

	/**
	 * An existing meta query with an OR relation must not widen the filtered results.
	 */
	public function test_filter_posts_by_metadata_with_existing_or_meta_query() {
		wp_set_current_user( self::$admin_user_id );
		list( $slug, $posts ) = $this->create_filter_fixtures( true );
		add_post_meta( $posts['missing'], 'ef_other_meta', 'yes' );

		$ids = $this->run_manage_posts_query( $slug, array(
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Test fixture.
				'relation' => 'OR',
				array(
					'key'     => 'ef_other_meta',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => 'ef_unused_meta',
					'compare' => 'EXISTS',
				),
			),
		) );

		$this->assertSame( array(), $ids );
	}

	/**
	 * An unknown field slug leaves the list unfiltered.
	 */
	public function test_filter_posts_by_metadata_ignores_unknown_field() {
		wp_set_current_user( self::$admin_user_id );
		list( , $posts ) = $this->create_filter_fixtures( true );

		$ids = $this->run_manage_posts_query( 'no-such-field' );

		$this->assertContains( $posts['missing'], $ids );
	}

	/**
	 * Hidden fields can be filtered by admins only.
	 */
	public function test_filter_posts_by_hidden_metadata_is_admin_only() {
		$editor_id            = self::factory()->user->create( array( 'role' => 'editor' ) );
		list( $slug, $posts ) = $this->create_filter_fixtures( false );

		wp_set_current_user( $editor_id );
		$this->assertContains( $posts['missing'], $this->run_manage_posts_query( $slug ), 'Editors should not filter by a hidden field.' );

		wp_set_current_user( self::$admin_user_id );
		$this->assertSame( array( $posts['set'] ), $this->run_manage_posts_query( $slug ), 'Admins should filter by a hidden field.' );
	}

	/**
	 * Post types the module is not enabled for are not filtered.
	 */
	public function test_filter_posts_by_metadata_skips_unsupported_post_types() {
		global $edit_flow;

		wp_set_current_user( self::$admin_user_id );
		list( $slug ) = $this->create_filter_fixtures( true );

		$meta_query = $this->on_manage_posts_screen( $slug, function () use ( $edit_flow ) {
			$GLOBALS['wp_the_query'] = new \WP_Query();
			$GLOBALS['wp_the_query']->set( 'post_type', 'attachment' );
			$edit_flow->editorial_metadata->filter_posts_by_metadata( $GLOBALS['wp_the_query'] );
			return $GLOBALS['wp_the_query']->get( 'meta_query' );
		} );

		$this->assertSame( '', $meta_query );
	}

	/**
	 * Secondary queries on the Manage Posts screen are not filtered.
	 */
	public function test_filter_posts_by_metadata_skips_secondary_queries() {
		global $edit_flow;

		wp_set_current_user( self::$admin_user_id );
		list( $slug ) = $this->create_filter_fixtures( true );

		$meta_query = $this->on_manage_posts_screen( $slug, function () use ( $edit_flow ) {
			$query = new \WP_Query();
			$edit_flow->editorial_metadata->filter_posts_by_metadata( $query );
			return $query->get( 'meta_query' );
		} );

		$this->assertSame( '', $meta_query );
	}
}
