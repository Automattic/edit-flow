<?php
/**
 * Translation loading and translated output tests.
 *
 * @package Automattic\EditFlow\Tests\Integration
 */

declare( strict_types=1 );

namespace Automattic\EditFlow\Tests\Integration;

use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * Scripts get their translations, and output stays correct on translated sites.
 */
class TranslationsTest extends TestCase {

	protected static $admin_user_id;

	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin_user_id = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	public static function wpTearDownAfterClass() {
		self::delete_user( self::$admin_user_id );
	}

	protected function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::$admin_user_id );
	}

	protected function tearDown(): void {
		unset( $_GET['page'] );
		parent::tearDown();
	}

	public function test_calendar_react_script_and_style_are_registered_for_translations_and_rtl(): void {
		global $edit_flow, $pagenow;

		add_filter(
			'ef_view_calendar_cap',
			static function () {
				return 'read';
			}
		);
		$edit_flow->calendar->init();
		$pagenow      = 'index.php';
		$_GET['page'] = 'calendar';
		$edit_flow->calendar->enqueue_admin_scripts();
		$edit_flow->calendar->add_admin_styles();

		$this->assertSame( 'edit-flow', wp_scripts()->registered['edit-flow-calendar-react-js']->textdomain );
		$this->assertSame( 'replace', wp_styles()->get_data( 'edit-flow-calendar-react-css', 'rtl' ) );
	}

	public function test_block_editor_script_and_style_are_registered_for_translations_and_rtl(): void {
		global $edit_flow, $post;

		$post = self::factory()->post->create_and_get();
		$edit_flow->custom_status->load_scripts_for_block_editor();
		$edit_flow->custom_status->load_styles_for_block_editor();

		$this->assertSame( 'edit-flow', wp_scripts()->registered['edit-flow-block-custom-status-script']->textdomain );
		$this->assertSame( 'replace', wp_styles()->get_data( 'edit-flow-block-custom-status-styles', 'rtl' ) );
	}
}
