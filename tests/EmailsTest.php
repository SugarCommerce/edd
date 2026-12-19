<?php
/**
 * Emails: a plugin email's row is installed before the email is sent.
 *
 * EDD's own lazy install answers false when it nests inside the email type's
 * lookup, so on a store that never opened Downloads > Emails the first send
 * of a plugin email found no row and went nowhere.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\EDD\Emails;
use PHPUnit\Framework\TestCase;

/**
 * Class EmailsTest
 */
final class EmailsTest extends TestCase {

	/**
	 * No rows, no templates, no hooks.
	 */
	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_reset();

		$GLOBALS['sugarcommerce_edd_emails']          = [];
		$GLOBALS['sugarcommerce_edd_email_templates'] = [];
		$GLOBALS['sugarcommerce_edd_current_filter']  = '';
	}

	/**
	 * A row, as EDD's Email object answers is_enabled().
	 *
	 * @param bool $enabled Whether it is switched on.
	 *
	 * @return object
	 */
	private function row( bool $enabled ): object {
		return new class( $enabled ) {
			/**
			 * @param bool $enabled Whether it is switched on.
			 */
			public function __construct( private bool $enabled ) {}

			/**
			 * @return bool
			 */
			public function is_enabled(): bool {
				return $this->enabled;
			}
		};
	}

	/**
	 * Register a template that installs a row, and count the installs.
	 *
	 * @param string $email_id The email's id.
	 * @param bool   $enabled  Whether the template starts switched on.
	 *
	 * @return object The template.
	 */
	private function template( string $email_id, bool $enabled = true ): object {
		$row = $this->row( $enabled );

		$template = new class( $email_id, $row ) {
			public int $installs = 0;

			/**
			 * @param string $email_id The email's id.
			 * @param object $row      The row it installs.
			 */
			public function __construct( private string $email_id, private object $row ) {}

			/**
			 * @return int
			 */
			public function install(): int {
				++$this->installs;
				$GLOBALS['sugarcommerce_edd_emails'][ $this->email_id ] = $this->row;

				return 1;
			}
		};

		$GLOBALS['sugarcommerce_edd_email_templates'][ $email_id ] = $template;

		return $template;
	}

	/**
	 * An email type, as EDD passes it to the filter.
	 *
	 * @param string $email_id The email's id.
	 *
	 * @return object
	 */
	private function type( string $email_id ): object {
		return new class( $email_id ) {
			/**
			 * @param string $id The email's id.
			 */
			public function __construct( private string $id ) {}

			/**
			 * @return string
			 */
			public function get_id(): string {
				return $this->id;
			}
		};
	}

	public function test_each_email_is_hooked_first_on_its_should_send_filter(): void {
		Emails::install_before_sending( 'one', '', 'two' );

		foreach ( [ 'one', 'two' ] as $email_id ) {
			$hooked = sugarcommerce_edd_hooked( 'edd_should_send_email_' . $email_id );

			$this->assertCount( 1, $hooked );
			$this->assertSame( [ Emails::class, 'should_send' ], $hooked[0]['callback'] );
			$this->assertSame( 1, $hooked[0]['priority'] );
			$this->assertSame( 2, $hooked[0]['args'] );
		}

		$this->assertSame( [], sugarcommerce_edd_hooked( 'edd_should_send_email_' ) );
	}

	public function test_a_missing_row_is_installed_and_the_email_sends(): void {
		$template = $this->template( 'note' );

		$this->assertTrue( Emails::should_send( false, $this->type( 'note' ) ) );
		$this->assertSame( 1, $template->installs );
		$this->assertNotFalse( edd_get_email( 'note' ) );
	}

	public function test_an_email_switched_off_stays_off(): void {
		$GLOBALS['sugarcommerce_edd_emails']['note'] = $this->row( false );
		$template                                 = $this->template( 'note' );

		$this->assertFalse( Emails::should_send( false, $this->type( 'note' ) ) );
		$this->assertSame( 0, $template->installs, 'A row that is there is not installed again.' );
	}

	public function test_a_template_that_installs_switched_off_does_not_send(): void {
		$this->template( 'note', false );

		$this->assertFalse( Emails::should_send( false, $this->type( 'note' ) ) );
	}

	public function test_yes_is_left_alone(): void {
		$template = $this->template( 'note' );

		$this->assertTrue( Emails::should_send( true, $this->type( 'note' ) ) );
		$this->assertSame( 0, $template->installs );
	}

	public function test_an_email_with_no_template_does_not_send(): void {
		$this->assertFalse( Emails::should_send( false, $this->type( 'unknown' ) ) );
	}

	public function test_the_id_comes_from_the_filter_when_no_type_is_passed(): void {
		$template = $this->template( 'note' );

		$GLOBALS['sugarcommerce_edd_current_filter'] = 'edd_should_send_email_note';

		$this->assertTrue( Emails::should_send( false ) );
		$this->assertSame( 1, $template->installs );
	}

	public function test_a_row_is_installed_once_however_often_it_is_asked(): void {
		$template = $this->template( 'note' );

		Emails::should_send( false, $this->type( 'note' ) );
		Emails::should_send( false, $this->type( 'note' ) );
		Emails::should_send( false );

		$this->assertSame( 1, $template->installs );
	}
}
