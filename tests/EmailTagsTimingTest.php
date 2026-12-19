<?php
/**
 * When email tags are registered, relative to EDD reading them.
 *
 * EDD fires edd_add_email_tags once, the first time anything needs its tags.
 * Plugins that boot on init create their factory after plugins_loaded, and
 * sometimes after EDD has already read its tags; either way the tags must
 * still reach EDD, once each.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\EDD\EmailTags;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Class EmailTagsTimingTest
 */
final class EmailTagsTimingTest extends TestCase {

	/**
	 * Reset the registry, the hooks and the registrations.
	 */
	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_reset();

		( new ReflectionProperty( EmailTags::class, 'registry' ) )->setValue( null, [] );

		$GLOBALS['edd_registered_email_tags'] = [];
	}

	/**
	 * Run what is hooked to an action, as WordPress would, and mark it done.
	 *
	 * @param string $hook Hook name.
	 */
	private function fire( string $hook ): void {
		$GLOBALS['sugarcommerce_edd']['did'][ $hook ] = 1;

		foreach ( sugarcommerce_edd_hooked( $hook ) as $hooked ) {
			call_user_func( $hooked['callback'] );
		}
	}

	/**
	 * The tag names EDD received, in order.
	 *
	 * @return string[]
	 */
	private function sent(): array {
		return array_column( $GLOBALS['edd_registered_email_tags'], 'tag' );
	}

	/**
	 * Created before plugins_loaded: the tags wait for EDD to ask.
	 */
	public function test_tags_registered_early_wait_for_edd(): void {
		EmailTags::register( 'a.php' )->tag( 'one' )->callback( fn() => 'x' )->register();

		$this->fire( 'plugins_loaded' );
		$this->assertSame( [], $this->sent(), 'Nothing is sent before EDD asks.' );

		$this->fire( 'edd_add_email_tags' );
		$this->assertSame( [ 'one' ], $this->sent() );
	}

	/**
	 * Created on init, before EDD asks: the factory hooks straight away.
	 */
	public function test_tags_registered_on_init_reach_edd(): void {
		$GLOBALS['sugarcommerce_edd']['did']['plugins_loaded'] = 1;

		EmailTags::register( 'a.php' )->tag( 'one' )->callback( fn() => 'x' )->register();

		$this->assertSame( [], sugarcommerce_edd_hooked( 'plugins_loaded' ), 'plugins_loaded has gone; nothing waits on it.' );

		$this->fire( 'edd_add_email_tags' );
		$this->assertSame( [ 'one' ], $this->sent() );
	}

	/**
	 * Created after EDD asked: each tag goes to EDD as it is added.
	 */
	public function test_tags_registered_after_edd_asked_go_straight_in(): void {
		$GLOBALS['sugarcommerce_edd']['did']['plugins_loaded']     = 1;
		$GLOBALS['sugarcommerce_edd']['did']['edd_add_email_tags'] = 1;

		$factory = EmailTags::register( 'a.php' );
		$factory->tag( 'one' )->callback( fn() => 'x' )->register();
		$factory->tag( 'two' )->callback( fn() => 'y' )->register();

		$this->assertSame( [ 'one', 'two' ], $this->sent() );
		$this->assertSame( [], sugarcommerce_edd_hooked( 'edd_add_email_tags' ) );
	}

	/**
	 * A tag added after EDD asked is sent, and the earlier ones are not resent.
	 */
	public function test_each_tag_is_sent_once(): void {
		$GLOBALS['sugarcommerce_edd']['did']['plugins_loaded'] = 1;

		$factory = EmailTags::register( 'a.php' );
		$factory->tag( 'one' )->callback( fn() => 'x' )->register();

		$this->fire( 'edd_add_email_tags' );

		$factory->tag( 'two' )->callback( fn() => 'y' )->register();
		$factory->register_tags();

		$this->assertSame( [ 'one', 'two' ], $this->sent() );
	}
}
