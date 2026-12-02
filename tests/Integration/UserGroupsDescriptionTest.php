<?php
/**
 * User Groups stored description integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use EF_User_Groups;
use EF_Usergroups_List_Table;
use Yoast\WPTestUtils\WPIntegration\TestCase;

class UserGroupsDescriptionTest extends TestCase {

	/**
	 * Create a user group term whose description holds the given encoded data.
	 *
	 * @param array $data Data to encode into the term description.
	 * @return int Term ID.
	 */
	private function create_term( array $data ): int {
		global $edit_flow;

		return self::factory()->term->create( array(
			'taxonomy'    => EF_User_Groups::taxonomy_key,
			'name'        => 'Stored Group',
			'slug'        => 'ef-usergroup-stored-group',
			'description' => $edit_flow->user_groups->get_encoded_description( $data ),
		) );
	}

	/**
	 * Term fields come from the term, not from its encoded description.
	 */
	public function test_term_fields_come_from_the_term(): void {
		global $edit_flow;

		$term_id = $this->create_term( array(
			'description' => 'Stored description',
			'user_ids'    => array( 1 ),
			'term_id'     => 999999,
			'name'        => 'Other name',
			'slug'        => 'other-slug',
			'taxonomy'    => 'category',
			'extra'       => 'value',
		) );

		$usergroup = $edit_flow->user_groups->get_usergroup_by( 'id', $term_id );

		$this->assertSame( $term_id, $usergroup->term_id );
		$this->assertSame( 'Stored Group', $usergroup->name );
		$this->assertSame( 'ef-usergroup-stored-group', $usergroup->slug );
		$this->assertSame( EF_User_Groups::taxonomy_key, $usergroup->taxonomy );
		$this->assertObjectNotHasProperty( 'extra', $usergroup );
		$this->assertSame( 'Stored description', $usergroup->description );
		$this->assertSame( array( 1 ), $usergroup->user_ids );
	}

	/**
	 * User IDs are always a list of positive integers.
	 *
	 * @dataProvider data_user_ids
	 *
	 * @param mixed $stored   Stored user IDs.
	 * @param array $expected Expected user IDs.
	 */
	public function test_user_ids_are_positive_integers( $stored, array $expected ): void {
		global $edit_flow;

		$term_id = $this->create_term( array(
			'description' => '',
			'user_ids'    => $stored,
		) );

		$usergroup = $edit_flow->user_groups->get_usergroup_by( 'id', $term_id );

		$this->assertSame( $expected, $usergroup->user_ids );
	}

	/**
	 * Data provider for test_user_ids_are_positive_integers().
	 *
	 * @return array[]
	 */
	public static function data_user_ids(): array {
		return array(
			'integers'        => array( array( 3, 7 ), array( 3, 7 ) ),
			'numeric strings' => array( array( '3', '7' ), array( 3, 7 ) ),
			'sparse keys'     => array(
				array(
					2 => 3,
					5 => 7,
				),
				array( 3, 7 ),
			),
			'mixed values'    => array( array( 3, 0, -7, 'text', null, true, array( 9 ) ), array( 3 ) ),
			'string'          => array( '3', array() ),
			'null'            => array( null, array() ),
		);
	}

	/**
	 * The description is always a string.
	 *
	 * @dataProvider data_descriptions
	 *
	 * @param array $stored Stored data.
	 */
	public function test_description_is_a_string( array $stored ): void {
		global $edit_flow;

		$term_id = $this->create_term( $stored );

		$usergroup = $edit_flow->user_groups->get_usergroup_by( 'id', $term_id );

		$this->assertSame( '', $usergroup->description );
		$this->assertSame( array( 3 ), $usergroup->user_ids );
	}

	/**
	 * Data provider for test_description_is_a_string().
	 *
	 * @return array[]
	 */
	public static function data_descriptions(): array {
		return array(
			'array'   => array(
				array(
					'description' => array( 'text' ),
					'user_ids'    => array( 3 ),
				),
			),
			'missing' => array( array( 'user_ids' => array( 3 ) ) ),
		);
	}

	/**
	 * Updating a user group found by lookup writes to that same term.
	 */
	public function test_update_writes_to_the_looked_up_term(): void {
		global $edit_flow;

		$other   = $edit_flow->user_groups->add_usergroup( array( 'name' => 'Other Group' ) );
		$term_id = $this->create_term( array(
			'description' => '',
			'user_ids'    => array(),
			'term_id'     => $other->term_id,
		) );

		$usergroup = $edit_flow->user_groups->get_usergroup_by( 'id', $term_id );
		$edit_flow->user_groups->add_user_to_usergroup( 1, $usergroup->term_id );

		$this->assertSame( array( 1 ), $edit_flow->user_groups->get_usergroup_by( 'id', $term_id )->user_ids );
		$this->assertSame( array(), $edit_flow->user_groups->get_usergroup_by( 'id', $other->term_id )->user_ids );
	}

	/**
	 * The list table row uses the term's own ID, name and user count.
	 */
	public function test_list_table_row(): void {
		global $edit_flow;

		$term_id = $this->create_term( array(
			'description' => 'Stored <em>description</em>',
			'user_ids'    => 'text',
			'term_id'     => '7 <b>text</b>',
			'name'        => 'Other name',
		) );

		$html = $this->render_row( $edit_flow->user_groups->get_usergroup_by( 'id', $term_id ) );

		$this->assertStringContainsString( '<tr id="usergroup-' . $term_id . '"', $html );
		$this->assertStringContainsString( '<div class="hidden" id="inline_' . $term_id . '">', $html );
		$this->assertStringContainsString( '<div class="name">Stored Group</div>', $html );
		$this->assertStringContainsString( '<div class="description">Stored &lt;em&gt;description&lt;/em&gt;</div>', $html );
		$this->assertStringContainsString( '>0</a>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	/**
	 * The list table outputs an integer ID when the group object is filtered.
	 */
	public function test_list_table_row_casts_filtered_term_id(): void {
		global $edit_flow;

		$term_id = $this->create_term( array(
			'description' => '',
			'user_ids'    => array(),
		) );

		add_filter( 'ef_usergroup_object', static function ( $usergroup ) use ( $term_id ) {
			$usergroup->term_id = $term_id . ' <b>text</b>';
			return $usergroup;
		} );

		$html = $this->render_row( $edit_flow->user_groups->get_usergroup_by( 'id', $term_id ) );

		$this->assertStringContainsString( '<div class="hidden" id="inline_' . $term_id . '">', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	/**
	 * Render a user group's list table row.
	 *
	 * @param object $usergroup User group.
	 * @return string Row HTML.
	 */
	private function render_row( $usergroup ): string {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		set_current_screen( 'edit-flow_page_ef-user-groups-settings' );

		$list_table = new EF_Usergroups_List_Table();
		$list_table->prepare_items();

		ob_start();
		$list_table->single_row( $usergroup );
		return ob_get_clean();
	}
}
