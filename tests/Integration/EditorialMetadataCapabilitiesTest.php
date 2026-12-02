<?php
/**
 * Editorial Metadata taxonomy capability integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use EF_Editorial_Metadata;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Test that editorial metadata fields are managed with the capability the settings screen requires.
 *
 * @covers EF_Editorial_Metadata::register_taxonomy
 */
class EditorialMetadataCapabilitiesTest extends TestCase {

	/**
	 * Editorial metadata module instance.
	 *
	 * @var EF_Editorial_Metadata
	 */
	protected $editorial_metadata;

	protected function setUp(): void {
		parent::setUp();

		global $edit_flow;
		$this->editorial_metadata = $edit_flow->editorial_metadata;
		$this->editorial_metadata->register_taxonomy();
		$this->reset_cache();
	}

	protected function tearDown(): void {
		$_GET  = array();
		$_POST = array();
		$this->reset_cache();

		parent::tearDown();
	}

	/**
	 * Clear the module's term cache, which outlives the database rollback between tests.
	 */
	private function reset_cache(): void {
		// Deleting a term that doesn't exist only resets the cache.
		$this->editorial_metadata->delete_editorial_metadata_term( 0 );
	}

	/**
	 * Every term capability resolves to the one the settings screen requires.
	 */
	public function test_taxonomy_capabilities_resolve_to_manage_options(): void {
		$caps = (array) get_taxonomy( EF_Editorial_Metadata::metadata_taxonomy )->cap;

		$this->assertEqualSets( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), array_keys( $caps ) );
		$this->assertSame( array( 'manage_options' ), array_values( array_unique( $caps ) ) );
	}

	/**
	 * Saving a post leaves the set of fields alone.
	 *
	 * @dataProvider data_roles
	 *
	 * @param string $role Role name.
	 */
	public function test_saving_a_post_does_not_add_a_field( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Example',
				'post_status' => 'draft',
				'tax_input'   => array( EF_Editorial_Metadata::metadata_taxonomy => 'Example field' ),
			)
		);

		$this->assertGreaterThan( 0, $post_id );
		$this->assertNull( term_exists( 'example-field', EF_Editorial_Metadata::metadata_taxonomy ) );
		$this->assertSame( array(), wp_get_object_terms( $post_id, EF_Editorial_Metadata::metadata_taxonomy ) );
	}

	/**
	 * Data provider for roles that don't manage the plugin's settings.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function data_roles(): array {
		return array(
			'contributor' => array( 'contributor' ),
			'editor'      => array( 'editor' ),
		);
	}

	/**
	 * Core's XML-RPC term methods follow the taxonomy's capabilities.
	 */
	public function test_xmlrpc_term_methods_respect_the_taxonomy_capabilities(): void {
		$field = $this->create_field();

		self::factory()->user->create(
			array(
				'role'       => 'editor',
				'user_login' => 'ef_metadata_editor',
				'user_pass'  => 'password',
			)
		);

		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
		add_filter( 'xmlrpc_enabled', '__return_true' );
		$server  = new \wp_xmlrpc_server();
		$content = array(
			'name'     => 'Renamed',
			'taxonomy' => EF_Editorial_Metadata::metadata_taxonomy,
		);

		$results = array(
			$server->wp_newTerm( array( 1, 'ef_metadata_editor', 'password', $content ) ),
			$server->wp_editTerm( array( 1, 'ef_metadata_editor', 'password', $field->term_id, $content ) ),
			$server->wp_deleteTerm( array( 1, 'ef_metadata_editor', 'password', EF_Editorial_Metadata::metadata_taxonomy, $field->term_id ) ),
		);

		foreach ( $results as $result ) {
			$this->assertInstanceOf( \IXR_Error::class, $result );
			$this->assertSame( 401, $result->code );
		}
		$this->assertNull( term_exists( 'renamed', EF_Editorial_Metadata::metadata_taxonomy ) );
		$this->assertSame( 'Example field', get_term( $field->term_id )->name );
	}

	/**
	 * Administrators can still add, edit and delete fields from the settings screen.
	 */
	public function test_settings_screen_manages_fields(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page = $this->editorial_metadata->module->settings_slug;

		$_GET  = array( 'page' => $page );
		$_POST = array(
			'submit'        => 'Add New Metadata Term',
			'form-action'   => 'add-term',
			'_wpnonce'      => wp_create_nonce( 'editorial-metadata-add-nonce' ),
			'metadata_name' => 'Example field',
			'metadata_type' => 'text',
		);
		$this->assertStringContainsString( 'message=term-added', $this->get_redirect( 'handle_add_editorial_metadata' ) );
		$field = $this->editorial_metadata->get_editorial_metadata_term_by( 'slug', 'example-field' );
		$this->assertIsObject( $field );

		$_GET  = array(
			'page'    => $page,
			'action'  => 'edit-term',
			'term-id' => $field->term_id,
		);
		$_POST = array(
			'submit'   => 'Update Metadata Term',
			'_wpnonce' => wp_create_nonce( 'editorial-metadata-edit-nonce' ),
			'name'     => 'Renamed',
		);
		$this->assertStringContainsString( 'message=term-updated', $this->get_redirect( 'handle_edit_editorial_metadata' ) );
		$this->assertSame( 'Renamed', get_term( $field->term_id )->name );

		$_GET  = array(
			'page'    => $page,
			'action'  => 'delete-term',
			'term-id' => $field->term_id,
			'nonce'   => wp_create_nonce( 'delete-term' ),
		);
		$_POST = array();
		$this->assertStringContainsString( 'message=term-deleted', $this->get_redirect( 'handle_delete_editorial_metadata' ) );
		$this->assertNull( get_term( $field->term_id ) );
	}

	/**
	 * Create an editorial metadata field.
	 *
	 * @return object Field.
	 */
	private function create_field(): object {
		$term = $this->editorial_metadata->insert_editorial_metadata_term(
			array(
				'name' => 'Example field',
				'type' => 'text',
			)
		);

		return $this->editorial_metadata->get_editorial_metadata_term_by( 'id', $term['term_id'] );
	}

	/**
	 * Run a settings screen handler and return where it redirects to.
	 *
	 * Throwing from the filter unwinds the handler before its exit.
	 *
	 * @param string $handler Handler method name.
	 * @return string Redirect location.
	 */
	private function get_redirect( string $handler ): string {
		$catch = function ( $location ) {
			throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output.
		};
		add_filter( 'wp_redirect', $catch );

		try {
			$this->editorial_metadata->$handler();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $catch );
		}

		return '';
	}
}
