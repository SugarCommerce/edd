# EDD

Thin helpers for Easy Digital Downloads add-ons: columns, settings, email
tags, exports, imports, logs and abilities, on EDD's own systems.

## What it does

EDD already has a place for most things an add-on adds: a registry for CSV
exports, a batch importer, a recount screen, log views, a settings API, an
email tag handler, a list of abilities. Each is reached through a different
hook with its own callback signature. This hands your additions to those
systems from one short array each, and fills the few gaps EDD leaves (a CSV
reader that keeps quoted line breaks, a settings sanitiser that holds a
select to its options), never a second copy of what EDD does.

## Features

* Add a column to the downloads or customers list, sortable on downloads
* Add a section of fields to a store settings tab, with its posted values
  kept to each field's options and limits
* Name your own pages in EDD's header bar, rather than "Fee-rules-test"
* Add a merge tag to EDD's emails, with a callback that cannot break the email
* Make sure an email your plugin adds to Downloads > Emails is sent the
  first time, on a store where nobody has opened that screen yet
* Add a CSV export to Reports > Export, its form drawn with EDD's own fields
* Add an importer to Tools > Import on EDD's own batch importer: one empty
  class and a callback for each row, with refused rows listed at the end
* Add columns to the exports EDD already has
* Add a view to Tools > Logs, or a tool to the recount screen
* Register your plugin's abilities as EDD's own (`edd/<slug>`), from short
  definitions, so they sit in EDD's category and its "let AI change store
  data" switch covers every write
* Make a single-use discount code that only one customer may spend -- by
  customer record or by email -- and switch it off again while unspent
* Keep a log of refused checkouts in EDD's own logs table, with a view on
  Tools > Logs, a "let them through" action, a daily clear-out and personal
  data export
* Give a sugarcommerce/conditions rule set EDD's conditions — cart, checkout,
  customer, order, product, store, commission and recipient — and answer its
  velocity rules from EDD's orders

## Installation

```bash
composer require sugarcommerce/edd
```

## Quick start

A sortable sale price column on the downloads list, after EDD's price:

```php
use SugarCommerce\EDD\Tables\Downloads;

add_action( 'admin_init', function () {
	Downloads::register( [
		'sale_price' => [
			'label'            => __( 'Sale Price', 'my-plugin' ),
			'position'         => 'after:price',
			'sortable'         => true,
			'numeric'          => true,
			'meta_key'         => '_my_sale_price',
			'display_callback' => fn( $value ) => '' === $value ? '&mdash;' : edd_currency_filter( edd_format_amount( $value ) ),
		],
	] );
} );
```

`Customers::register()` takes the same shape for the customers list. EDD's
customer table cannot sort an added column.

## An email added to Downloads > Emails

EDD keeps each email's wording and on/off switch in a row of its emails
table, added the first time Downloads > Emails lists the email. Sent before
then, EDD's own install answers false and the email is dropped without a
word. Name your emails once, where you register them:

```php
use SugarCommerce\EDD\Emails;

Emails::install_before_sending( 'my_plugin_receipt', 'my_plugin_alert' );
```

Every send of those emails, from anywhere, then installs the row first when it
is missing. An email the store owner switched off stays off.

## A section on the store settings

A section on one of Downloads > Settings' tabs, with EDD's own field arrays.
Register it on `plugins_loaded` or `init`: EDD reads its settings once, on
`admin_init`.

```php
use SugarCommerce\EDD\Settings;

add_action( 'init', function () {
	Settings::register( 'emails', 'contact_form', __( 'Contact Form', 'my-plugin' ), [
		'contact_form_rate_limit' => [
			'name' => __( 'Messages per hour', 'my-plugin' ),
			'type' => 'number',
			'min'  => 0,
			'max'  => 100,
			'std'  => 5,
		],
		'contact_form_subjects'   => [
			'name'     => __( 'Subjects to choose from', 'my-plugin' ),
			'type'     => 'textarea',
			'sanitize' => fn( $value, array $field ) => my_clean_lines( $value ),
		],
	] );
} );
```

On save, a number is cast and kept between `min` and `max`, a checkbox is
`1` or EDD's `-1`, and a select, radio or multicheck keeps only its options
(an unknown choice becomes `std`). Text and textareas are left to EDD's own
type sanitizing. A field's `sanitize` callable replaces the default for that
field; `'sanitize'` in the fifth argument runs on the whole section last.

A section already on the tab keeps its name: register into EDD's own
`main` on the emails tab, for example, and your fields join it under
"General" without renaming it.

`Settings::keys( 'emails', 'contact_form' )` lists the setting ids that store
something. An uninstall script loads none of your plugin, so it writes its
keys out and strips them with sugarcommerce/support's
`Cleanup::option_keys( 'edd_settings', $keys )`; a test can check that list
against `Settings::keys()`.

## EDD conditions

sugarcommerce/conditions is the rules engine; it knows nothing about EDD.
Its EDD conditions live here: require `sugarcommerce/conditions` alongside
this library to use them.

```php
use SugarCommerce\EDD\Conditions;
use SugarCommerce\Conditions\Conditions as Rules;

add_action( 'init', function () {
	Rules::use_prefix( 'myshop' );
	Conditions\Conditions::register();   // velocity counts + cart clock, for this prefix

	Rules::register( 'myshop_rule', [
		'conditions' => Conditions\Cart::get_all() + Conditions\Customer::get_all(),
	] );
} );
```

Each group (`Cart`, `Checkout`, `Customer`, `Order`, `Product`, `Store`,
`Commission`, `Recipient`) has `get_all()`, an `id => configuration` map to
pass whole or pick from; `Conditions\Conditions::get_all()` is every group.

`Conditions\Conditions::register()` hooks `Conditions\Velocity` onto the
`{prefix}_conditions_velocity_*` filters at priority 20, so EDD's orders
answer orders by IP or email, distinct emails/IPs, failed orders and
same-product orders — unless a filter at an earlier priority already
answered. Blocked attempts and card fingerprints are not EDD's to count.
The same-product counts read `product_ids` from the rule's arguments.
Refunds are not orders here: EDD keeps each one as its own order row, and
only sales are counted.

## Abilities on EDD's list

EDD 3.7.1 registers its abilities from one list, `edd/abilities/registered`,
under its own `edd` category, and refuses every write ability until the store
owner turns on Downloads > Tools > AI's "let abilities change store data". Put
a plugin's abilities on that list and they are EDD's in every way: named
`edd/<slug>`, beside EDD's own, behind the same switch.

EDD builds each ability with `new $class()`, so each one names a class: an
empty one in your plugin, extending this package's `ReadAbility` (for `read`)
or `WriteAbility` (for `write` and `destroy`). The class finds its definition
by its own name; everything else is the definition.

```php
use SugarCommerce\EDD\Abilities;

final class ThingList extends Abilities\ReadAbility {}
final class ThingCreate extends Abilities\WriteAbility {}

Abilities::register( 'my_plugin', [
	'capability' => 'manage_shop_settings',
	'abilities'  => static fn (): array => [
		'my-thing-list'   => [
			'class'       => ThingList::class,
			'label'       => __( 'List things', 'my-plugin' ),
			'description' => __( 'Every thing, newest first.', 'my-plugin' ),
			'kind'        => 'read',
			'input'       => [ 'search' => [ 'type' => 'string' ] ],
			'execute'     => [ Things::class, 'list' ],
		],
		'my-thing-create' => [
			'class'    => ThingCreate::class,
			'kind'     => 'write',
			'input'    => [ 'name' => [ 'type' => 'string' ], 'order' => [ 'type' => 'integer' ] ],
			'required' => [ 'name' ],
			'execute'  => [ Things::class, 'create' ],
		],
	],
] );
```

The definitions are the ones sugarcommerce/rules and sugarcommerce/rest take
(`label`, `description`, `kind`, `input`, `required`, `output`, `execute`,
`capability`, `meta`), plus `class`. EDD checks the
input against the schema, refusing properties it does not name, before
`execute` runs. `meta` is added to EDD's, so sugarcommerce/cli's `meta.cli`
still reaches the command line. A write whose class is a `ReadAbility` is left
off the list, so nothing that changes the store slips past the switch.

## A code for one customer

EDD's discounts have no "this customer only", so `Discounts\CustomerCodes`
keeps the owner in the discount's meta, under your plugin's own key, and
refuses the code to anybody else at the checkout. The codes are your
plugin's to draw (sugarcommerce/security's `Code`, as a rule); one another
discount already has is drawn again.

```php
use SugarCommerce\EDD\Discounts\CustomerCodes;
use SugarCommerce\Security\Code;

$codes = new CustomerCodes( 'my_plugin_customer' );
$codes->hooks(); // where the plugin loads: refuse the codes to anybody else

$id = $codes->make(
	[
		'name'              => 'Thank you, order #1042',
		'amount_type'       => 'percent',
		'amount'            => 10,
		'min_charge_amount' => 20,
		'end_date'          => CustomerCodes::ends( 30 ), // the end of the store's day, 30 days on
	],
	$customer_id, // or an email address, for somebody not a customer yet
	static fn(): string => Code::discount( 'THANKS', 8 )
);

CustomerCodes::rate( 'percent', 10 );   // "10%"
CustomerCodes::take_back( $id );        // switched off, if nobody spent it
```

It is single use and once a customer unless the fields say otherwise; any
other field is as `edd_add_discount()` takes it.

## A log of refused checkouts

A plugin that refuses checkouts (by country, IP address or anything else)
writes each refusal to EDD's `edd_logs` under its own log type: the reason,
what was refused (the title, so the list's search finds it), the email (the
content), the rule that matched, the cart's total and products. There is no
new table. `Refusals\Refusals::register()` also adds them to EDD's own
Downloads > Tools > Logs as a view of their own, on EDD's log table with its
dates, a reason filter, and the plugin's row actions asked first in a dialog;
only a shop manager (`manage_shop_settings`) sees it. It clears out entries
older than the plugin's setting from a daily WP-Cron job in bounded batches,
because EDD's own log pruning is off until the store turns it on, and answers
WordPress's personal data export and erasure for an address, which EDD's
privacy tools do not cover for other log types. Require
`sugarcommerce/list-tables`, `sugarcommerce/custom-tables` and
`sugarcommerce/privacy` alongside this library to use it.

```php
use SugarCommerce\EDD\Refusals\Refusals;

add_action( 'init', function () {
	Refusals::register( 'my_country_rules', [
		'type'    => 'country_refusal',               // EDD log type, at most 20 characters
		'label'   => __( 'Checkouts refused by country', 'my-plugin' ),
		'name'    => __( 'My Country Rules', 'my-plugin' ),
		'reasons' => [ 'blocked' => __( 'Blocked country', 'my-plugin' ) ],
		'days'    => fn(): int => (int) edd_get_option( 'my_refusal_log_days', 90 ),
		'subject' => [ 'label' => __( 'Country', 'my-plugin' ), 'name' => fn( $entry ) => edd_get_country_name( $entry->subject ) ],
		'view'    => [ 'label' => __( 'Refused by Country', 'my-plugin' ), 'empty' => __( 'Nothing refused yet.', 'my-plugin' ), 'actions' => [ /* row actions */ ] ],
	] );
} );

// Where the checkout is refused, after edd_set_error():
Refusals::get( 'my_country_rules' )?->record( 'blocked', $country, [ 'rule' => $country ], (array) $posted );
```

Hooks start with the id: `{id}_record_refusal`, `{id}_refusal_recorded` and
`{id}_refusal_log_days`. The daily job is `{id}_prune_refusals`; clear it on
deactivation. Its tests run in their own process: `phpunit -c phpunit-refusals.xml.dist`
(`composer test` runs both).

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later
* Easy Digital Downloads 3.0 or later (3.7 for the refused-checkout log, 3.7.1
  for the abilities)
* sugarcommerce/columns (the table columns' base class)
* sugarcommerce/conditions, for the EDD conditions only
* sugarcommerce/list-tables, data and privacy, for the refused-checkout log only

## License

GPL-2.0-or-later
