<?php
/**
 * Adding email tags to EDD.
 *
 * The tags reach EDD through edd_add_email_tag(), whenever EDD reads its
 * tags: before or after the plugin registers them. The callback EDD gets is a
 * wrapper around the plugin's, held here to what EDD's Handler does with it:
 * it is called with either an Email object or a plain context string, and
 * whatever it returns goes into the email.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\EDD\EmailTags;
use SugarCommerce\EDD\Tests\Doubles\FakeEmail;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/Doubles/FakeEmail.php';

/**
 * Class EmailTagsTest
 */
final class EmailTagsTest extends TestCase {

	/**
	 * No hooks, no actions run, nothing handed to EDD.
	 */
	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_reset();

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
	 * The callback EDD was handed for one tag, after EDD has read its tags.
	 *
	 * @param callable $callback The plugin's callback.
	 *
	 * @return callable
	 */
	private function wrapped( callable $callback ): callable {
		$GLOBALS['sugarcommerce_edd']['did']['edd_add_email_tags'] = 1;

		EmailTags::register( [ 'thing' => [ 'callback' => $callback ] ] );

		return $GLOBALS['edd_registered_email_tags'][0]['func'];
	}

	/**
	 * A tag reaches EDD with the six arguments in EDD's own order.
	 */
	public function test_a_tag_is_handed_to_edd_in_order(): void {
		EmailTags::register(
			[
				'order_note' => [
					'description' => 'The note',
					'label'       => 'Order Note',
					'callback'    => static fn() => 'x',
					'contexts'    => [ 'order' ],
					'recipients'  => [ 'admin' ],
				],
			]
		);

		$this->fire( 'edd_add_email_tags' );

		$this->assertCount( 1, $GLOBALS['edd_registered_email_tags'] );

		$sent = $GLOBALS['edd_registered_email_tags'][0];

		$this->assertSame( 'order_note', $sent['tag'] );
		$this->assertSame( 'The note', $sent['description'] );
		$this->assertSame( 'Order Note', $sent['label'], 'The label is the fourth argument, not the contexts.' );
		$this->assertSame( [ 'order' ], $sent['contexts'] );
		$this->assertSame( [ 'admin' ], $sent['recipients'] );
		$this->assertIsCallable( $sent['func'] );
	}

	/**
	 * What a tag leaves out is left to EDD's own defaults.
	 */
	public function test_a_missing_label_contexts_and_recipients_are_left_to_edd(): void {
		$this->wrapped( static fn() => 'x' );

		$sent = $GLOBALS['edd_registered_email_tags'][0];

		$this->assertSame( '', $sent['label'], 'EDD makes the label from the name.' );
		$this->assertSame( '', $sent['description'] );
		$this->assertNull( $sent['contexts'], 'EDD defaults to the order context.' );
		$this->assertNull( $sent['recipients'] );
	}

	/**
	 * Registered before EDD reads its tags: they wait, then go in once.
	 */
	public function test_tags_registered_early_wait_for_edd(): void {
		EmailTags::register( [ 'one' => [ 'callback' => static fn() => 'x' ] ] );

		$this->assertSame( [], $this->sent(), 'Nothing is sent before EDD asks.' );

		$this->fire( 'edd_add_email_tags' );

		$this->assertSame( [ 'one' ], $this->sent() );
	}

	/**
	 * Registered after EDD read its tags: straight in, with nothing left waiting.
	 */
	public function test_tags_registered_after_edd_asked_go_straight_in(): void {
		$GLOBALS['sugarcommerce_edd']['did']['edd_add_email_tags'] = 1;

		EmailTags::register( [ 'one' => [ 'callback' => static fn() => 'x' ] ] );
		EmailTags::register( [ 'two' => [ 'callback' => static fn() => 'y' ] ] );

		$this->assertSame( [ 'one', 'two' ], $this->sent() );
		$this->assertSame( [], sugarcommerce_edd_hooked( 'edd_add_email_tags' ) );
	}

	/**
	 * A tag without a callback is left out, and the developer told.
	 */
	public function test_a_tag_without_a_callback_is_left_out(): void {
		$GLOBALS['sugarcommerce_edd']['did']['edd_add_email_tags'] = 1;

		EmailTags::register(
			[
				'broken' => [ 'label' => 'Broken' ],
				'wrong'  => [ 'callback' => 'no_such_function' ],
				'fine'   => [ 'callback' => static fn() => 'x' ],
			]
		);

		$this->assertSame( [ 'fine' ], $this->sent() );
		$this->assertCount( 2, $GLOBALS['sugarcommerce_edd']['wrong'] );
	}

	/**
	 * The wrapper returns what the callback returned.
	 */
	public function test_the_wrapper_returns_the_callback_result(): void {
		$callback = $this->wrapped( static fn( $id, $object, $email ) => 'the value ' . $id );

		$this->assertSame( 'the value 1', $callback( 1, null, 'order' ) );
	}

	/**
	 * EDD passes a context string when there is no email object.
	 *
	 * Handler::do_tag() sends its Email if set and the context otherwise, so
	 * a plain string is a normal call, not an edge case.
	 */
	public function test_a_context_string_reaches_the_callback(): void {
		$callback = $this->wrapped( static fn( $id, $object, $email ) => $email );

		$this->assertSame( 'order', $callback( 1, null, 'order' ) );
	}

	/**
	 * EDD passes its Email object when one is in play.
	 */
	public function test_an_email_object_reaches_the_callback(): void {
		$callback = $this->wrapped( static fn( $id, $object, $email ) => $email->get_context() );

		$this->assertSame( 'order', $callback( 1, null, new FakeEmail( 'order' ) ) );
	}

	/**
	 * A callback that throws gives an empty tag, not a broken email, and is logged.
	 */
	public function test_a_throwing_callback_is_contained(): void {
		$callback = $this->wrapped( static fn() => throw new RuntimeException( 'boom' ) );

		$this->assertSame( '', $callback( 1, null, 'order' ) );
		$this->assertSame( [ 'Email tag {thing}: boom' ], $GLOBALS['sugarcommerce_edd']['log'] );
	}

	/**
	 * A callback returning null gives an empty string.
	 *
	 * EDD puts the return value straight into the content, and null would
	 * surface as a deprecation once it reaches preg_replace_callback.
	 */
	public function test_a_null_return_becomes_a_string(): void {
		$callback = $this->wrapped( static fn() => null );

		$this->assertSame( '', $callback( 1, null, 'order' ) );
	}
}
