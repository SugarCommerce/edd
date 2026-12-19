<?php
/**
 * Store settings sections.
 *
 * The hooks are recorded by the bootstrap rather than run, so each test
 * calls what was hooked the way EDD would: the section list, the tab's
 * settings, and the section's sanitize filter on save.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\EDD\Settings;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use WP_Error;

/**
 * Class SettingsTest
 */
final class SettingsTest extends TestCase {

	/**
	 * Reset the hooks and the registry.
	 */
	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_reset();

		( new ReflectionProperty( Settings::class, 'registry' ) )->setValue( null, [] );
	}

	/**
	 * Run the callbacks hooked to a filter, in order.
	 *
	 * @param string $hook  Hook name.
	 * @param mixed  $value The value filtered.
	 *
	 * @return mixed
	 */
	private function filter( string $hook, $value ) {
		foreach ( sugarcommerce_edd_hooked( $hook ) as $hooked ) {
			$value = call_user_func( $hooked['callback'], $value );
		}

		return $value;
	}

	/**
	 * A section with one field of each kind the defaults cover.
	 *
	 * @param array $extra More fields.
	 *
	 * @return Settings
	 */
	private function section( array $extra = [] ): Settings {
		$section = Settings::register(
			'emails',
			'contact_form',
			'Contact Form',
			$extra + [
				'cf_header' => [ 'type' => 'header', 'name' => 'Heading' ],
				'cf_limit'  => [ 'type' => 'number', 'min' => 0, 'max' => 50, 'std' => 5 ],
				'cf_rate'   => [ 'type' => 'number', 'min' => '0.5', 'max' => '2.5', 'step' => '0.1' ],
				'cf_on'     => [ 'type' => 'checkbox' ],
				'cf_sort'   => [ 'type' => 'select', 'options' => [ 'a' => 'A', 'b' => 'B' ], 'std' => 'b' ],
				'cf_pick'   => [ 'type' => 'select', 'options' => [ 'a' => 'A' ] ],
				'cf_multi'  => [ 'type' => 'select', 'multiple' => true, 'options' => [ 'a' => 'A', 'b' => 'B' ] ],
				'cf_where'  => [ 'type' => 'multicheck', 'options' => [ 'x' => 'X', 'y' => 'Y' ] ],
				'cf_text'   => [ 'type' => 'text' ],
			]
		);

		$this->assertInstanceOf( Settings::class, $section );

		return $section;
	}

	/**
	 * The section is named on its tab, beside what is already there.
	 */
	public function test_the_section_is_added_to_the_tab(): void {
		$this->section();

		$this->assertSame(
			[
				'main'         => 'General',
				'contact_form' => 'Contact Form',
			],
			$this->filter( 'edd_settings_sections_emails', [ 'main' => 'General' ] )
		);
	}

	/**
	 * Fields put in a section EDD already has leave its name alone.
	 */
	public function test_an_existing_section_keeps_its_name(): void {
		Settings::register( 'emails', 'main', 'Attachments', [ 'attach_one' => [ 'type' => 'checkbox' ] ] );

		$this->assertSame(
			[ 'main' => 'General' ],
			$this->filter( 'edd_settings_sections_emails', [ 'main' => 'General' ] )
		);
	}

	/**
	 * The privacy tab reads its sections through a singular filter.
	 */
	public function test_the_privacy_tab_uses_its_own_filter(): void {
		Settings::register( 'privacy', 'mine', 'Mine', [ 'p_one' => [ 'type' => 'text' ] ] );

		$this->assertNotEmpty( sugarcommerce_edd_hooked( 'edd_settings_section_privacy' ) );
		$this->assertSame( [], sugarcommerce_edd_hooked( 'edd_settings_sections_privacy' ) );
	}

	/**
	 * Fields reach EDD under the section, unchanged but for their id.
	 */
	public function test_fields_are_added_under_the_section_unchanged(): void {
		$this->section();

		$settings = $this->filter( 'edd_settings_emails', [ 'main' => [ 'x' => [] ] ] );

		$this->assertArrayHasKey( 'main', $settings, 'Other sections stay.' );
		$this->assertSame(
			[ 'type' => 'number', 'min' => 0, 'max' => 50, 'std' => 5, 'id' => 'cf_limit' ],
			$settings['contact_form']['cf_limit']
		);
	}

	/**
	 * A listed field keyed by number is keyed by its id.
	 */
	public function test_a_listed_field_is_keyed_by_its_id(): void {
		Settings::register( 'misc', 'mine', 'Mine', [ [ 'id' => 'listed', 'type' => 'text' ] ] );

		$this->assertSame( [ 'listed' ], array_keys( $this->filter( 'edd_settings_misc', [] )['mine'] ) );
	}

	/**
	 * Fields another plugin put in the same section are kept.
	 */
	public function test_fields_already_in_the_section_are_kept(): void {
		$this->section();

		$settings = $this->filter( 'edd_settings_emails', [ 'contact_form' => [ 'theirs' => [ 'id' => 'theirs' ] ] ] );

		$this->assertArrayHasKey( 'theirs', $settings['contact_form'] );
		$this->assertArrayHasKey( 'cf_limit', $settings['contact_form'] );
	}

	/**
	 * Registering the section again adds to it.
	 */
	public function test_registering_again_adds_fields(): void {
		$first  = $this->section();
		$second = Settings::register( 'emails', 'contact_form', '', [ 'cf_more' => [ 'type' => 'text' ] ] );

		$this->assertSame( $first, $second );
		$this->assertContains( 'cf_more', Settings::keys( 'emails', 'contact_form' ) );
		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_settings_emails' ), 'Hooked once.' );
		$this->assertSame( [ 'contact_form' => 'Contact Form' ], $this->filter( 'edd_settings_sections_emails', [] ), 'An empty label keeps the name.' );
	}

	/**
	 * The keys are the fields that store something.
	 */
	public function test_keys_leave_out_fields_that_store_nothing(): void {
		$this->section();
		Settings::register( 'misc', 'other', 'Other', [ 'o_one' => [ 'type' => 'text' ], 'o_note' => [ 'type' => 'descriptive_text' ] ] );

		$this->assertNotContains( 'cf_header', Settings::keys() );
		$this->assertSame( [ 'o_one' ], Settings::keys( 'misc' ) );
		$this->assertSame( [ 'o_one' ], Settings::keys( 'misc', 'other' ) );
		$this->assertSame( [], Settings::keys( 'misc', 'contact_form' ) );
		$this->assertCount( 9, Settings::keys() );
	}

	/**
	 * Which fields store nothing is EDD's list, read as it stands.
	 */
	public function test_keys_follow_edds_list_of_types_that_store_nothing(): void {
		Settings::register( 'misc', 'other', 'Other', [ 'o_one' => [ 'type' => 'text' ], 'o_raw' => [ 'type' => 'raw_html' ] ] );

		$GLOBALS['sugarcommerce_edd_non_setting_types'] = [ 'raw_html' ];

		try {
			$this->assertSame( [ 'o_one' ], Settings::keys( 'misc', 'other' ) );
		} finally {
			unset( $GLOBALS['sugarcommerce_edd_non_setting_types'] );
		}
	}

	/**
	 * Missing ids and bad callbacks are refused.
	 */
	public function test_bad_input_is_refused(): void {
		$this->assertSame( 'invalid_settings_section', Settings::register( '', 'x', 'X', [] )->get_error_code() );
		$this->assertSame( 'missing_settings_field_id', Settings::register( 'misc', 'x', 'X', [ [ 'type' => 'text' ] ] )->get_error_code() );
		$this->assertSame( 'invalid_settings_field', Settings::register( 'misc', 'x', 'X', [ 'a' => 'text' ] )->get_error_code() );
		$this->assertSame( 'invalid_settings_field_sanitize', Settings::register( 'misc', 'x', 'X', [ 'a' => [ 'sanitize' => 'no_such_function' ] ] )->get_error_code() );
		$this->assertSame( 'invalid_settings_sanitize', Settings::register( 'misc', 'x', 'X', [], [ 'sanitize' => 'no_such_function' ] )->get_error_code() );
		$this->assertInstanceOf( WP_Error::class, Settings::register( 'misc', '!!', 'X', [] ) );
		$this->assertSame( [], sugarcommerce_edd_hooked( 'edd_settings_misc' ), 'A refused section is not registered.' );
	}

	/**
	 * Registering after admin_init says so.
	 */
	public function test_registering_late_is_flagged(): void {
		$this->section();
		$this->assertSame( [], $GLOBALS['sugarcommerce_edd']['wrong'] );

		$GLOBALS['sugarcommerce_edd']['did']['admin_init'] = 1;
		Settings::register( 'misc', 'late', 'Late', [ 'l' => [ 'type' => 'text' ] ] );

		$this->assertCount( 1, $GLOBALS['sugarcommerce_edd']['wrong'] );
	}

	/**
	 * Sanitize the section's posted values.
	 *
	 * @param array $input Posted values.
	 *
	 * @return array
	 */
	private function save( array $input ): array {
		return $this->filter( 'edd_settings_emails-contact_form_sanitize', $input );
	}

	/**
	 * Numbers are cast and clamped; what is not a number is left out.
	 */
	public function test_numbers_are_clamped(): void {
		$this->section();

		$this->assertSame( 50, $this->save( [ 'cf_limit' => '900' ] )['cf_limit'] );
		$this->assertSame( 0, $this->save( [ 'cf_limit' => '-3' ] )['cf_limit'] );
		$this->assertSame( 7, $this->save( [ 'cf_limit' => '7.9' ] )['cf_limit'] );
		$this->assertSame( '', $this->save( [ 'cf_limit' => '' ] )['cf_limit'] );
		$this->assertArrayNotHasKey( 'cf_limit', $this->save( [ 'cf_limit' => 'lots' ] ) );
		$this->assertSame( 2.5, $this->save( [ 'cf_rate' => '9' ] )['cf_rate'] );
		$this->assertSame( 1.2, $this->save( [ 'cf_rate' => '1.2' ] )['cf_rate'] );
	}

	/**
	 * A checkbox is 1 or EDD's -1.
	 */
	public function test_checkboxes_are_one_or_minus_one(): void {
		$this->section();

		$this->assertSame( '1', $this->save( [ 'cf_on' => 'yes' ] )['cf_on'] );
		$this->assertSame( '-1', $this->save( [ 'cf_on' => '-1' ] )['cf_on'] );
		$this->assertSame( '-1', $this->save( [ 'cf_on' => '' ] )['cf_on'] );
	}

	/**
	 * A select keeps to its options, falling back to std or out.
	 */
	public function test_selects_keep_to_their_options(): void {
		$this->section();

		$this->assertSame( 'a', $this->save( [ 'cf_sort' => 'a' ] )['cf_sort'] );
		$this->assertSame( 'b', $this->save( [ 'cf_sort' => 'zzz' ] )['cf_sort'] );
		$this->assertArrayNotHasKey( 'cf_pick', $this->save( [ 'cf_pick' => 'zzz' ] ) );
		$this->assertSame( [ 'b' ], $this->save( [ 'cf_multi' => [ 'b', 'nope', [ 'a' ] ] ] )['cf_multi'] );
	}

	/**
	 * A multicheck keeps only its option keys, ticked or not.
	 */
	public function test_multichecks_keep_to_their_options(): void {
		$this->section();

		$this->assertSame(
			[ 'x' => '1', 'y' => '0' ],
			$this->save( [ 'cf_where' => [ 'x' => '1', 'y' => '0', 'evil' => '1' ] ] )['cf_where']
		);
		$this->assertSame( '-1', $this->save( [ 'cf_where' => '-1' ] )['cf_where'], 'EDD reads -1 as none ticked.' );
	}

	/**
	 * Text is EDD's to sanitize; keys not posted and keys not ours are left alone.
	 */
	public function test_other_values_pass_through(): void {
		$this->section();

		$saved = $this->save( [ 'cf_text' => '<b>Hi</b>', 'not_ours' => '999' ] );

		$this->assertSame( '<b>Hi</b>', $saved['cf_text'] );
		$this->assertSame( '999', $saved['not_ours'] );
		$this->assertArrayNotHasKey( 'cf_limit', $saved );
	}

	/**
	 * A field's own callback replaces the default, and null leaves it out.
	 */
	public function test_a_field_callback_replaces_the_default(): void {
		$this->section(
			[
				'cf_upper' => [ 'type' => 'text', 'sanitize' => static fn( $value, array $field ) => strtoupper( $value ) . $field['id'] ],
				'cf_drop'  => [ 'type' => 'number', 'sanitize' => static fn() => null ],
			]
		);

		$saved = $this->save( [ 'cf_upper' => 'abc', 'cf_drop' => '5' ] );

		$this->assertSame( 'ABCcf_upper', $saved['cf_upper'] );
		$this->assertArrayNotHasKey( 'cf_drop', $saved );
		$this->assertArrayNotHasKey(
			'sanitize',
			$this->filter( 'edd_settings_emails', [] )['contact_form']['cf_upper'],
			'The callback is not handed to EDD.'
		);
	}

	/**
	 * The section's own callback runs last, on everything posted.
	 */
	public function test_the_section_callback_runs_last(): void {
		Settings::register(
			'emails',
			'contact_form',
			'Contact Form',
			[ 'cf_limit' => [ 'type' => 'number', 'max' => 10 ] ],
			[
				'sanitize' => static function ( array $input ): array {
					$input['seen'] = $input['cf_limit'];

					return $input;
				},
			]
		);

		$this->assertSame( 10, $this->save( [ 'cf_limit' => '50' ] )['seen'] );
	}
}
