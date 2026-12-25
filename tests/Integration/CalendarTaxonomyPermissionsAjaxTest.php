<?php
/**
 * Calendar taxonomy field permission integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use WPAjaxDieContinueException;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CalendarTaxonomyPermissionsAjaxTest extends AjaxTestCase {

	protected function setUp(): void {
		parent::setUp();

		global $edit_flow;
		$edit_flow->calendar->install();
		$edit_flow->editorial_metadata->install();
		$edit_flow->notifications->install();

		// The calendar only registers its AJAX actions for users who can view it.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$edit_flow->calendar->init();
		$edit_flow->editorial_metadata->init();
	}

	/**
	 * Internal taxonomies aren't calendar fields, whatever the user's capabilities.
	 *
	 * @dataProvider data_internal_taxonomies
	 *
	 * @param string $taxonomy Taxonomy name.
	 */
	public function test_internal_taxonomies_are_not_updated( string $taxonomy ): void {
		$this->assertTrue( taxonomy_exists( $taxonomy ) );

		$post_id = $this->create_draft_as( 'administrator' );
		$current = self::factory()->term->create( array( 'taxonomy' => $taxonomy ) );
		$other   = self::factory()->term->create( array( 'taxonomy' => $taxonomy ) );
		wp_set_object_terms( $post_id, array( $current ), $taxonomy );

		$response = $this->update_taxonomy( $post_id, $taxonomy, (string) $other );

		$this->assertStringContainsString( '"status":"error"', $response );
		$this->assertSame( array( $current ), $this->get_term_ids( $post_id, $taxonomy ) );
	}

	/**
	 * Data provider for internal taxonomies.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function data_internal_taxonomies(): array {
		return array(
			'followers'          => array( 'following_users' ),
			'user groups'        => array( 'ef_usergroup' ),
			'editorial metadata' => array( 'ef_editorial_meta' ),
			'custom statuses'    => array( 'post_status' ),
		);
	}

	/**
	 * A user needs the taxonomy's own assign_terms capability to update it.
	 *
	 * @dataProvider data_assign_terms
	 *
	 * @param string $role     Role of the user making the request.
	 * @param string $expected Expected response status.
	 */
	public function test_taxonomy_update_requires_assign_terms( string $role, string $expected ): void {
		register_taxonomy(
			'ef_test_topic',
			'post',
			array(
				'label'        => 'Topics',
				'public'       => true,
				'capabilities' => array( 'assign_terms' => 'edit_others_posts' ),
			)
		);

		$post_id = $this->create_draft_as( $role );
		$current = self::factory()->term->create( array( 'taxonomy' => 'ef_test_topic' ) );
		$other   = self::factory()->term->create( array( 'taxonomy' => 'ef_test_topic' ) );
		wp_set_object_terms( $post_id, array( $current ), 'ef_test_topic' );

		$response = $this->update_taxonomy( $post_id, 'ef_test_topic', (string) $other );

		$this->assertStringContainsString( '"status":"' . $expected . '"', $response );
		$this->assertSame(
			array( 'success' === $expected ? $other : $current ),
			$this->get_term_ids( $post_id, 'ef_test_topic' )
		);
	}

	/**
	 * Data provider for taxonomy updates.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function data_assign_terms(): array {
		return array(
			'without the capability' => array( 'contributor', 'error' ),
			'with the capability'    => array( 'editor', 'success' ),
		);
	}

	/**
	 * Tags stay editable for anyone who can edit the post and assign tags.
	 *
	 * @dataProvider data_tag_roles
	 *
	 * @param string $role Role of the user making the request.
	 */
	public function test_tags_are_updated( string $role ): void {
		$post_id = $this->create_draft_as( $role );
		$tag     = self::factory()->tag->create( array( 'name' => 'Existing Tag' ) );

		$response = $this->update_taxonomy( $post_id, 'post_tag', 'Existing Tag' );

		$this->assertStringContainsString( '"status":"success"', $response );
		$this->assertSame( array( $tag ), $this->get_term_ids( $post_id, 'post_tag' ) );
	}

	/**
	 * Data provider for roles that can assign tags.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function data_tag_roles(): array {
		return array(
			'editor'      => array( 'editor' ),
			'contributor' => array( 'contributor' ),
		);
	}

	/**
	 * Create a draft owned by a new user, and make them the current user.
	 *
	 * @param string $role Role for the user.
	 * @return int Post ID.
	 */
	private function create_draft_as( string $role ): int {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );

		return self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $user_id,
			)
		);
	}

	/**
	 * Get the IDs of a post's terms.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return int[]
	 */
	private function get_term_ids( int $post_id, string $taxonomy ): array {
		return wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
	}

	/**
	 * Send a calendar taxonomy update and return the response body.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy name.
	 * @param string $value    Submitted value.
	 * @return string
	 */
	private function update_taxonomy( int $post_id, string $taxonomy, string $value ): string {
		$_POST['nonce']          = wp_create_nonce( 'ef-calendar-modify' );
		$_POST['post_id']        = $post_id;
		$_POST['metadata_type']  = 'taxonomy';
		$_POST['metadata_term']  = $taxonomy;
		$_POST['metadata_value'] = $value;

		try {
			$this->_handleAjax( 'ef_calendar_update_metadata' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return (string) $this->_last_response;
	}
}
