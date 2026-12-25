<?php
/**
 * Capabilities of the user groups taxonomy in core's term AJAX actions.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use WPAjaxDieContinueException;
use WPAjaxDieStopException;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class UserGroupsTaxonomyCapabilitiesAjaxTest extends AjaxTestCase {

	protected function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';

		global $edit_flow;
		$edit_flow->user_groups->install();
		$edit_flow->notifications->install();

		add_action( 'wp_ajax_add-tag', 'wp_ajax_add_tag' );
		add_action( 'wp_ajax_inline-save-tax', 'wp_ajax_inline_save_tax' );
		add_action( 'wp_ajax_delete-tag', 'wp_ajax_delete_tag' );
	}

	/**
	 * Adding, editing and deleting groups needs the capability to manage user groups.
	 *
	 * @dataProvider data_term_actions
	 *
	 * @param string $action      AJAX action.
	 * @param string $nonce_field Nonce field name.
	 * @param string $nonce       Nonce action, in which %d is the term ID.
	 */
	public function test_editor_cannot_manage_groups( string $action, string $nonce_field, string $nonce ): void {
		global $edit_flow;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$usergroup = $edit_flow->user_groups->add_usergroup( array( 'name' => 'Fact Checkers' ) );

		$_POST = array(
			'taxonomy'   => 'ef_usergroup',
			'screen'     => 'edit-ef_usergroup',
			'tag-name'   => 'Designers',
			'name'       => 'Designers',
			'tag_ID'     => $usergroup->term_id,
			'tax_ID'     => $usergroup->term_id,
			$nonce_field => wp_create_nonce( sprintf( $nonce, $usergroup->term_id ) ),
		);

		$message = null;
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieStopException $e ) {
			$message = $e->getMessage();
		} catch ( WPAjaxDieContinueException $e ) {
			$message = $e->getMessage();
		}

		$this->assertSame( '-1', $message );
		$this->assertNull( term_exists( 'Designers', 'ef_usergroup' ) );
		$this->assertSame( 'Fact Checkers', get_term( $usergroup->term_id, 'ef_usergroup' )->name );
	}

	/**
	 * Data provider for core's term actions.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function data_term_actions(): array {
		return array(
			'add'    => array( 'add-tag', '_wpnonce_add-tag', 'add-tag' ),
			'edit'   => array( 'inline-save-tax', '_inline_edit', 'taxinlineeditnonce' ),
			'delete' => array( 'delete-tag', '_ajax_nonce', 'delete-tag_%d' ),
		);
	}

	/**
	 * The notifications meta box saves groups for users who can edit subscriptions.
	 */
	public function test_meta_box_saves_groups_for_author(): void {
		global $edit_flow;

		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $user_id );
		$post_id   = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $user_id,
			)
		);
		$usergroup = $edit_flow->user_groups->add_usergroup( array( 'name' => 'Fact Checkers' ) );

		$_POST = array(
			'_nonce'                => wp_create_nonce( 'save_user_usergroups' ),
			'post_id'               => $post_id,
			'ef_notifications_name' => 'following_usergroups[]',
			'user_group_ids'        => array( $usergroup->term_id ),
		);
		try {
			$this->_handleAjax( 'save_notifications' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$this->assertSame( array( $usergroup->term_id ), $edit_flow->notifications->get_following_usergroups( $post_id, 'ids' ) );
	}
}
