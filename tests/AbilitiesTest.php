<?php
/**
 * A plugin's abilities on EDD's list.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\EDD\Abilities;
use SugarCommerce\EDD\Tests\Doubles\Abilities\ThingCreate;
use SugarCommerce\EDD\Tests\Doubles\Abilities\ThingDelete;
use SugarCommerce\EDD\Tests\Doubles\Abilities\ThingList;
use EDD\Abilities\Loader;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once __DIR__ . '/Doubles/abilities.php';

/**
 * Class AbilitiesTest
 */
final class AbilitiesTest extends TestCase {

	/**
	 * Start with no sets, nothing hooked, and EDD's write switch off.
	 */
	protected function setUp(): void {
		parent::setUp();

		if ( ! SUGARCOMMERCE_EDD_HAS_EDD_ABILITIES ) {
			$this->markTestSkipped( 'Easy Digital Downloads 3.7.1 or later is not beside the libraries (or at EDD_PLUGIN_DIR).' );
		}

		sugarcommerce_edd_reset();
		Abilities::reset();

		$GLOBALS['sugarcommerce_edd_options']   = [];
		$GLOBALS['sugarcommerce_edd_abilities'] = [];

		Abilities::register(
			'things',
			[
				'capability' => 'manage_things',
				'abilities'  => static fn (): array => [
					'thing-list'   => [
						'class'       => ThingList::class,
						'label'       => 'List things',
						'description' => 'Every thing.',
						'kind'        => 'read',
						'input'       => [ 'number' => [ 'type' => 'integer' ] ],
						'output'      => [ 'things' => [ 'type' => 'array' ] ],
						'meta'        => [ 'cli' => [ 'fields' => [ 'id' ] ] ],
						'execute'     => static fn ( array $input ): array => [ 'things' => array_fill( 0, $input['number'] ?? 1, 'thing' ) ],
					],
					'thing-create' => [
						'class'    => ThingCreate::class,
						'label'    => 'Create a thing',
						'kind'     => 'write',
						'input'    => [
							'name'  => [ 'type' => 'string' ],
							'order' => [ 'type' => 'integer' ],
						],
						'required' => [ 'name' ],
						'execute'  => static fn ( array $input ): array => [ 'name' => $input['name'] ],
					],
					'thing-delete' => [
						'class'      => ThingDelete::class,
						'kind'       => 'destroy',
						'capability' => 'delete_things',
						'execute'    => static fn (): WP_Error => new WP_Error( 'nope', 'Not today.' ),
					],
					'thing-wrong'  => [
						'class'   => ThingList::class,
						'kind'    => 'write',
						'execute' => static fn (): array => [],
					],
				],
			]
		);
	}

	public function test_the_abilities_join_edds_list_under_their_slugs(): void {
		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd/abilities/registered' ) );

		$list = Abilities::add( [ 'order-read' => 'EDD\\Abilities\\Orders\\Read' ] );

		$this->assertSame( 'EDD\\Abilities\\Orders\\Read', $list['order-read'] );
		$this->assertSame( ThingList::class, $list['thing-list'] );
		$this->assertSame( ThingCreate::class, $list['thing-create'] );
		$this->assertSame( ThingDelete::class, $list['thing-delete'] );
	}

	public function test_reset_forgets_the_hook_as_well_as_the_sets(): void {
		Abilities::reset();
		sugarcommerce_edd_reset();

		$this->assertSame( [], Abilities::add( [] ) );

		Abilities::register( 'other', [ 'abilities' => [] ] );

		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd/abilities/registered' ), 'Registering after a reset hooks again.' );
	}

	public function test_a_write_on_a_read_class_is_left_off_so_it_cannot_dodge_the_switch(): void {
		$this->assertArrayNotHasKey( 'thing-wrong', Abilities::add( [] ) );
		$this->assertNotEmpty( $GLOBALS['sugarcommerce_edd']['wrong'] );
	}

	public function test_a_slug_already_on_the_list_keeps_its_class(): void {
		$this->assertSame( 'Theirs', Abilities::add( [ 'thing-list' => 'Theirs' ] )['thing-list'] );
	}

	public function test_each_class_is_built_as_edds_registry_builds_one_from_its_name_alone(): void {
		foreach ( Abilities::add( [] ) as $slug => $class_name ) {
			$this->assertTrue( is_subclass_of( $class_name, \EDD\Abilities\Ability::class ), $slug );

			$ability = new $class_name();

			$this->assertSame( 'edd/' . $slug, $ability->get_name() );
		}
	}

	public function test_a_read_registers_with_edds_category_annotations_and_its_own_meta(): void {
		( new ThingList() )->register();

		$args = $GLOBALS['sugarcommerce_edd_abilities']['edd/thing-list'];

		$this->assertSame( 'List things', $args['label'] );
		$this->assertSame( 'Every thing.', $args['description'] );
		$this->assertSame( Loader::CATEGORY, $args['category'] );
		$this->assertTrue( $args['meta']['annotations']['readonly'] );
		$this->assertTrue( $args['meta']['show_in_rest'] );
		$this->assertSame( [ 'fields' => [ 'id' ] ], $args['meta']['cli'] );
		$this->assertFalse( $args['input_schema']['additionalProperties'] );
		$this->assertSame( [], $args['input_schema']['default'] );
		$this->assertSame( 'object', $args['output_schema']['type'] );
		$this->assertSame( [], sugarcommerce_edd_hooked( 'wp_register_ability_args' ), 'The meta filter is taken off again.' );
	}

	public function test_a_read_runs_its_definition_on_checked_input(): void {
		$ability = new ThingList();

		$this->assertSame( [ 'things' => [ 'thing', 'thing' ] ], $ability->execute( [ 'number' => '2' ] ) );
		$this->assertInstanceOf( WP_Error::class, $ability->execute( [ 'colour' => 'red' ] ) );
		$this->assertTrue( $ability->check_permissions(), 'Reads are not behind the switch.' );
	}

	public function test_a_write_is_refused_while_edds_switch_is_off_and_allowed_when_on(): void {
		$ability = new ThingCreate();

		$this->assertFalse( $ability->check_permissions( [ 'name' => 'A' ] ) );

		$GLOBALS['sugarcommerce_edd_options'][ Loader::WRITE_SETTING ] = true;

		$this->assertTrue( $ability->check_permissions( [ 'name' => 'A' ] ) );

		$GLOBALS['edd_rc_test_caps'] = [ 'manage_options' ];

		$this->assertFalse( $ability->check_permissions( [ 'name' => 'A' ] ), 'The switch never replaces the capability.' );

		unset( $GLOBALS['edd_rc_test_caps'] );
	}

	public function test_a_write_needs_its_required_input(): void {
		$ability = new ThingCreate();

		$this->assertSame( 'edd_ability_missing_input', $ability->execute( [] )->get_error_code() );
		$this->assertSame( [ 'name' => 'A' ], $ability->execute( [ 'name' => 'A' ] ) );
	}

	public function test_the_input_schema_builds_on_edds(): void {
		( new ThingCreate() )->register();
		( new ThingDelete() )->register();

		$create = $GLOBALS['sugarcommerce_edd_abilities']['edd/thing-create']['input_schema'];
		$delete = $GLOBALS['sugarcommerce_edd_abilities']['edd/thing-delete']['input_schema'];

		$this->assertSame( [ 'name' ], $create['required'] );
		$this->assertArrayNotHasKey( 'default', $create, 'Something is required, so nothing is not a default.' );
		$this->assertSame( [ 'name', 'order' ], array_keys( $create['properties'] ) );
		$this->assertSame(
			[
				'type'                 => 'object',
				'additionalProperties' => false,
				'default'              => [],
			],
			$delete,
			'No input: EDD\'s own empty object.'
		);
	}

	public function test_a_definition_with_an_empty_capability_takes_the_sets(): void {
		Abilities::register(
			'things',
			[
				'capability' => 'manage_things',
				'abilities'  => [
					'thing-list' => [
						'class'      => ThingList::class,
						'kind'       => 'read',
						'capability' => '',
					],
				],
			]
		);

		$this->assertSame( 'manage_things', Abilities::definitions( 'things' )['thing-list']['capability'] );
	}

	public function test_a_destroy_is_destructive_with_its_own_capability(): void {
		( new ThingDelete() )->register();

		$args = $GLOBALS['sugarcommerce_edd_abilities']['edd/thing-delete'];

		$this->assertTrue( $args['meta']['annotations']['destructive'] );
		$this->assertFalse( $args['meta']['annotations']['readonly'] );
		$this->assertSame( 'thing-delete', $args['label'], 'No label: the slug.' );
		$this->assertSame( 'thing-delete', $args['description'], 'No description: the label.' );
		$this->assertSame( 'nope', ( new ThingDelete() )->execute()->get_error_code() );

		$GLOBALS['sugarcommerce_edd_options'][ Loader::WRITE_SETTING ] = true;
		$GLOBALS['edd_rc_test_caps']                                = [ 'manage_things' ];

		$this->assertFalse( ( new ThingDelete() )->check_permissions() );

		unset( $GLOBALS['edd_rc_test_caps'] );
	}
}
