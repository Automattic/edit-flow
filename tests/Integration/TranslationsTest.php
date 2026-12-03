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

	/**
	 * Translate a string in the edit-flow domain for the rest of the test.
	 *
	 * @param string $original    The English string.
	 * @param string $translation The translation to return.
	 */
	private function translate( string $original, string $translation ): void {
		add_filter(
			'gettext',
			static function ( $text, $untranslated, $domain ) use ( $original, $translation ) {
				return ( 'edit-flow' === $domain && $original === $untranslated ) ? $translation : $text;
			},
			10,
			3
		);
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

	public function test_calendar_checkbox_editor_preselects_no_on_a_translated_site(): void {
		global $edit_flow;

		$this->translate( 'No', 'Nein' );
		$this->translate( 'Yes', 'Ja' );

		// The calendar passes the translated display value of an unchecked checkbox.
		$html = $edit_flow->calendar->get_editable_html( 'checkbox', __( 'No', 'edit-flow' ) );

		$this->assertStringStartsWith( '<select class="metadata-edit"><option value="0">Nein</option>', $html );
	}

	public function test_editorial_metadata_type_column_shows_the_translated_type(): void {
		set_current_screen( 'edit-post' );
		$this->translate( 'Checkbox', 'Kontrollkästchen' );

		$table = new \EF_Editorial_Metadata_List_Table();

		$this->assertSame( 'Kontrollkästchen', $table->column_default( (object) array( 'type' => 'checkbox' ), 'type' ) );
	}
}
