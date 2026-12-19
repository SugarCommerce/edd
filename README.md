# EDD Registrars

Adds columns, fields, email tags, exporters and tools to Easy Digital Downloads
without writing the hook plumbing each one normally needs.

## What it does

Every extension point EDD offers — a column on the orders table, a field on a
download, a tag in an email, a CSV export, a recount tool — is reached through
a different hook, with a different callback signature and a different set of
things you have to remember. This registers all of them the same way: describe
what you want as an array, and the wiring is done.

It replaces eight separate packages that each did one of these.

## Features

* Add a column to the orders, downloads, customers, discounts, licences,
  commissions or subscriptions table, sortable if you want it to be
* Put fields on a download's settings, its price options, or a sidebar metabox
* Add a section of fields to a store settings tab, with its posted values
  kept to each field's options and limits
* Name your own pages in EDD's header bar, rather than "Fee-rules-test"
* Add a merge tag to EDD's emails, with a preview value so the email tester
  shows something real, whenever your plugin boots
* Make sure an email your plugin adds to Downloads > Emails is sent the
  first time, on a store where nobody has opened that screen yet
* Ship a CSV exporter, batched, without writing a batch processor
* Add an importer to Tools > Import on EDD's own batch importer: one empty
  class and a callback for each row, with refused rows listed at the end
* Add columns to the exports EDD already has
* Show a figure on the customer screen alongside EDD's own
* Add a view to the logs screen
* Add a tool to the recount screen, with the batch loop handled
* Register your plugin's abilities as EDD's own (`edd/<slug>`), from short
  definitions, so they sit in EDD's category and its "let AI change store
  data" switch covers every write
* Keep a log of refused checkouts in EDD's own logs table, with a list, a
  "let them through" action, a daily clear-out and personal data export
* Give a sugarcommerce/conditions rule set EDD's conditions — cart, checkout,
  customer, order, product, store, commission and recipient — and answer its
  velocity rules from EDD's order tables

## Installation

```bash
composer require arraypress/edd-registrars
```

## Quick start

A column showing what each order was worth in the customer's own currency,
sortable, on the orders table:

```php
edd_register_order_columns( [
	'local_total' => [
		'label'            => __( 'Local total', 'my-plugin' ),
		'sortable'         => true,
		'position'         => 'after:amount',
		'display_callback' => function ( $order ) {
			return edd_currency_filter(
				edd_format_amount( $order->total ),
				$order->currency
			);
		},
	],
] );
```

## An email added to Downloads > Emails

EDD keeps each email's wording and on/off switch in a row of its emails
table, added the first time Downloads > Emails lists the email. Sent before
then, EDD's own install answers false and the email is dropped without a
word. Name your emails once, where you register them:

```php
use ArrayPress\EDD\Register\Emails;

Emails::install_before_sending( 'my_plugin_receipt', 'my_plugin_alert' );
```

Every send of those emails, from anywhere, then installs the row first when it
is missing. An email the store owner switched off stays off.
`Emails::ensure_installed( 'my_plugin_receipt' )` installs one row directly.

## A section on the store settings

A section on one of Downloads > Settings' tabs, with EDD's own field arrays.
Register it on `plugins_loaded` or `init`: EDD reads its settings once, on
`admin_init`.

```php
use ArrayPress\EDD\Register\Settings;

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
`edd_register_custom_settings_section()` takes the same arguments.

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
The 195 EDD conditions wp-conditions carried live here, with the same ids,
labels and answers, so rules saved against them keep working. Require
`sugarcommerce/conditions` alongside this library to use them.

```php
use ArrayPress\EDD\Register\Conditions;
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
The same-product counts read `product_ids` from the rule's arguments;
`Conditions\Velocity::cart_product_ids()` gives the live cart's.

| wp-conditions | Here |
|---|---|
| `ArrayPress\Conditions\Conditions\EDD\{Cart, …, Recipient}` | `ArrayPress\EDD\Register\Conditions\{Cart, …, Recipient}` |
| `ArrayPress\Conditions\Conditions\EDD\Conditions` | `ArrayPress\EDD\Register\Conditions\Conditions` (+ `register()`) |
| `ArrayPress\Conditions\Integrations\EDD\*`, `Helpers\{Address, CartClock}` | `ArrayPress\EDD\Register\Conditions\Data\*` (CartClock is EDD-only now) |
| the EDD order counts in `Helpers\Velocity` | `Conditions\Velocity`, on the prefixed filters |
| the live cart read for same-product counts | pass `product_ids` (`Velocity::cart_product_ids()`) |

Fixed on the way: the cart's product-age conditions (average, newest, oldest,
median) compared a UTC publish date with the site's local time, so every
age was off by the site's UTC offset.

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
use ArrayPress\EDD\Register\Abilities;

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
			// The order it changed: EDD notes on it who changed it.
			'note'     => static fn ( array $input, array $answer ): ?array => [ $input['order'], 'order' ],
		],
	],
] );
```

The definitions are the ones sugarcommerce/rules and sugarcommerce/rest take
(`label`, `description`, `kind`, `input`, `required`, `output`, `execute`,
`capability`, `annotations`, `meta`), plus `class` and `note`. EDD checks the
input against the schema, refusing properties it does not name, before
`execute` runs. `meta` is added to EDD's, so sugarcommerce/cli's `meta.cli`
still reaches the command line. A write whose class is a `ReadAbility` is left
off the list, so nothing that changes the store slips past the switch.
`Abilities::names( 'my_plugin' )` lists the full names.

## A log of refused checkouts

A plugin that refuses checkouts (by country, IP address or anything else)
writes each refusal to EDD's `edd_logs` under its own log type: the reason,
what was refused (the title, so the list's search finds it), the email (the
content), the rule that matched, the cart's total and products. There is no
new table. `Refusals\Refusals::register()` also lists them under Downloads on
sugarcommerce/list-tables, filtered by reason and period, with the plugin's own
row actions asked first in a dialog. It clears out entries older than the
plugin's setting from a daily WP-Cron job in bounded batches, answers
WordPress's personal data export and erasure for an address, and names the
type in EDD 3.7's log registry. Require `sugarcommerce/list-tables`,
`sugarcommerce/custom-tables` and `sugarcommerce/privacy` alongside this library to
use it.

```php
use ArrayPress\EDD\Register\Refusals\Refusals;

add_action( 'init', function () {
	Refusals::register( 'my_country_rules', [
		'type'    => 'country_refusal',               // EDD log type, at most 20 characters
		'label'   => __( 'Checkouts refused by country', 'my-plugin' ),
		'name'    => __( 'My Country Rules', 'my-plugin' ),
		'reasons' => [ 'blocked' => __( 'Blocked country', 'my-plugin' ) ],
		'days'    => fn(): int => (int) edd_get_option( 'my_refusal_log_days', 90 ),
		'subject' => [ 'label' => __( 'Country', 'my-plugin' ), 'name' => fn( $entry ) => edd_get_country_name( $entry->subject ) ],
		'screen'  => [ 'page_title' => __( 'Checkouts Refused by Country', 'my-plugin' ), 'row_actions' => [ /* tables row actions */ ] ],
	] );
} );

// Where the checkout is refused, after edd_set_error():
Refusals::get( 'my_country_rules' )?->record( 'blocked', $country, [ 'rule' => $country ], (array) $posted );
```

Hooks start with the id: `{id}_record_refusal`, `{id}_refusal_recorded` and
`{id}_refusal_log_days`. The daily job is `{id}_prune_refusals`; clear it on
deactivation. One page of the list is four queries, however many rows it
shows. Its tests run in their own process: `phpunit -c phpunit-refusals.xml.dist`
(`composer test` runs both).

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later
* Easy Digital Downloads 3.0 or later (3.7 for the refused-checkout log, 3.7.1
  for the abilities)
* sugarcommerce/columns (the table columns' base class; it replaced
  arraypress/wp-register-columns, and wp-array-utils is no longer needed)
* sugarcommerce/conditions, for the EDD conditions only
* sugarcommerce/list-tables, data and privacy, for the refused-checkout log only

## License

GPL-2.0-or-later
