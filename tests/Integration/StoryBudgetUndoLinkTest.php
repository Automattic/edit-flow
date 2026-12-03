<?php
/**
 * Story Budget "Undo" link integration tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

class StoryBudgetUndoLinkTest extends TestCase {

	/**
	 * Original $_GET, restored after each test.
	 *
	 * @var array
	 */
	private $original_get;

	public function set_up() {
		parent::set_up();

		$this->original_get = $_GET;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	public function tear_down() {
		$_GET = $this->original_get;

		parent::tear_down();
	}

	/**
	 * The link carries the trashed posts' ids and a valid bulk action nonce.
	 */
	public function test_undo_link_targets_the_trashed_posts() {
		$post_ids = self::factory()->post->create_many( 2 );
		array_map( 'wp_trash_post', $post_ids );

		$args = $this->get_undo_link_args( implode( ',', $post_ids ) );

		$this->assertUndoArgs( 'post', implode( ',', $post_ids ), $args );
	}

	/**
	 * The link returns to the list table of the trashed post's own type.
	 */
	public function test_undo_link_uses_the_post_type_of_the_trashed_post() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		wp_trash_post( $page_id );

		$args = $this->get_undo_link_args( (string) $page_id );

		$this->assertUndoArgs( 'page', (string) $page_id, $args );
	}

	/**
	 * Only the numeric part of each id reaches the link.
	 *
	 * @dataProvider data_ids_suffixes
	 *
	 * @param string $suffix Text following the post id.
	 */
	public function test_undo_link_contains_only_numeric_ids( $suffix ) {
		$post_id = self::factory()->post->create();

		$args = $this->get_undo_link_args( $post_id . $suffix );

		$this->assertUndoArgs( 'post', (string) $post_id, $args );
	}

	/**
	 * Data provider for test_undo_link_contains_only_numeric_ids().
	 *
	 * @return array[]
	 */
	public function data_ids_suffixes() {
		return array(
			'ampersand'   => array( '&foo' ),
			'equals sign' => array( '=foo' ),
			'brackets'    => array( '[foo]' ),
			'empty ids'   => array( ',,0' ),
			'text id'     => array( ',foo' ),
		);
	}

	/**
	 * Without a usable post, the notice is shown without the link.
	 *
	 * @dataProvider data_ids_without_post
	 *
	 * @param string|array|null $ids Requested ids, or null when absent.
	 */
	public function test_no_undo_link_without_a_post( $ids ) {
		$output = $this->get_messages( $ids );

		$this->assertStringContainsString( '1 item moved to the trash.', $output );
		$this->assertStringNotContainsString( '<a ', $output );
	}

	/**
	 * Data provider for test_no_undo_link_without_a_post().
	 *
	 * @return array[]
	 */
	public function data_ids_without_post() {
		return array(
			'absent'       => array( null ),
			'empty'        => array( '' ),
			'text'         => array( 'foo' ),
			'zero'         => array( '0' ),
			'array'        => array( array( '1' ) ),
			'unknown post' => array( (string) PHP_INT_MAX ),
		);
	}

	/**
	 * Assert the link's query arguments are exactly those of core's own "Undo" link.
	 *
	 * @param string $post_type Expected post type.
	 * @param string $ids       Expected ids.
	 * @param array  $args      Actual query arguments.
	 */
	private function assertUndoArgs( $post_type, $ids, $args ) {
		$this->assertNotFalse( wp_verify_nonce( $args['_wpnonce'] ?? '', 'bulk-posts' ) );
		unset( $args['_wpnonce'] );

		$this->assertSame(
			array(
				'post_type' => $post_type,
				'doaction'  => 'undo',
				'action'    => 'untrash',
				'ids'       => $ids,
			),
			$args
		);
	}

	/**
	 * Get the query arguments of the printed "Undo" link.
	 *
	 * @param string $ids Requested ids.
	 * @return array Query arguments.
	 */
	private function get_undo_link_args( $ids ) {
		$this->assertSame( 1, preg_match( '/<a href="([^"]+)">Undo<\/a>/', $this->get_messages( $ids ), $matches ) );

		$url = html_entity_decode( $matches[1], ENT_QUOTES );
		$this->assertStringStartsWith( admin_url( 'edit.php?' ), $url );

		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );

		return $args;
	}

	/**
	 * The restore notice is printed once, and the request argument cleared as for the trash notice.
	 */
	public function test_restore_notice_clears_the_untrashed_argument() {
		global $edit_flow;

		$_GET['untrashed'] = '2';
		ob_start();
		$edit_flow->story_budget->print_messages();
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( '2 items restored from the Trash.', $output );
		$this->assertArrayNotHasKey( 'untrashed', $_GET );
	}

	/**
	 * Get the output of the Story Budget messages after trashing a post.
	 *
	 * @param string|array|null $ids Requested ids, or null when absent.
	 * @return string Printed messages.
	 */
	private function get_messages( $ids ) {
		global $edit_flow;

		$_GET['trashed'] = '1';
		if ( null !== $ids ) {
			$_GET['ids'] = wp_slash( $ids );
		}

		ob_start();
		$edit_flow->story_budget->print_messages();

		return (string) ob_get_clean();
	}
}
