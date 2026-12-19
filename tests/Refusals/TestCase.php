<?php
/**
 * What every test starts from.
 *
 * @package SugarCommerce\EDD\Refusals
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests\Refusals;

use PHPUnit\Framework\TestCase as Base;
use SugarCommerce\EDD\Refusals\Log;
use SugarCommerce\EDD\Refusals\Refusals;

/**
 * Nobody signed in, no hooks, no logs, and a log over two reasons.
 */
abstract class TestCase extends Base {

	/**
	 * The log under test.
	 *
	 * @var Log
	 */
	protected Log $log;

	protected function setUp(): void {
		parent::setUp();

		refusals_reset();
		Refusals::reset();

		$this->log = new Log( 'test_shop', self::config() );
	}

	/**
	 * A plugin's settings.
	 *
	 * @param array $over What to change.
	 *
	 * @return array
	 */
	protected static function config( array $over = [] ): array {
		return array_merge(
			[
				'type'    => 'test_refusal',
				'label'   => 'Refused by test',
				'reasons' => [
					'blocked'     => 'Blocked',
					'not_allowed' => 'Not allowed',
				],
				'days'    => 90,
				'subject' => [ 'label' => 'Country' ],
				'facts'   => [ 'user_agent' => 'Browser' ],
			],
			$over
		);
	}

	/**
	 * A stored entry, dated as given, straight into the stub.
	 *
	 * @param string $type    Its log type.
	 * @param string $date    UTC.
	 * @param string $email   The email.
	 * @param string $reason  The reason.
	 * @param string $subject What was refused.
	 *
	 * @return int
	 */
	protected static function stored( string $type = 'test_refusal', string $date = '', string $email = '', string $reason = 'blocked', string $subject = 'DE' ): int {
		$id = edd_add_log(
			[
				'object_type'  => null,
				'object_id'    => 0,
				'type'         => $type,
				'title'        => $subject,
				'content'      => $email,
				'date_created' => '' !== $date ? $date : gmdate( 'Y-m-d H:i:s' ),
			]
		);

		edd_add_log_meta( $id, Log::REASON, $reason );
		edd_add_log_meta( $id, Log::FACTS, [ 'total' => 10.0, 'currency' => 'USD', 'products' => [] ] );

		return $id;
	}
}
