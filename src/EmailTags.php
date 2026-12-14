<?php
/**
 * Class Email Tags
 *
 * Factory for creating and registering email tags
 *
 * @package     ArrayPress/EDD/Register/EmailTags
 * @copyright   Copyright (c) 2024, ArrayPress Limited
 * @license     GPL2+
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace ArrayPress\EDD\Register;

class EmailTags {

	/**
	 * Registry of all factories
	 *
	 * @var array
	 */
	private static array $registry = [];

	/**
	 * Plugin file path
	 *
	 * @var string
	 */
	private string $file;

	/**
	 * Registered tags
	 *
	 * @var array
	 */
	private array $tags = [];

	/**
	 * How many of the tags have been handed to EDD.
	 *
	 * @var int
	 */
	private int $sent = 0;

	/**
	 * Whether EDD has read its tags, so a tag added now goes straight to it.
	 *
	 * @var bool
	 */
	private bool $live = false;

	/**
	 * Get or create a factory instance for a plugin
	 *
	 * @param string $file Plugin file path
	 *
	 * @return self
	 */
	public static function register( string $file ): self {
		if ( ! isset( self::$registry[ $file ] ) ) {
			self::$registry[ $file ] = new self( $file );
		}

		return self::$registry[ $file ];
	}

	/**
	 * Get all registered tags for a plugin
	 *
	 * @param string $file Plugin file path
	 *
	 * @return array
	 */
	public static function get_by( string $file ): array {
		if ( isset( self::$registry[ $file ]->tags ) ) {
			return self::$registry[ $file ]->tags;
		}

		return [];
	}

	/**
	 * Initialize the factory
	 *
	 * Plugins that boot on init are created after plugins_loaded has fired,
	 * so waiting for it would wait forever: the factory initializes straight
	 * away then.
	 *
	 * @param string $file Plugin file path
	 */
	private function __construct( string $file ) {
		$this->file = $file;

		if ( did_action( 'plugins_loaded' ) ) {
			$this->initialize();
		} else {
			add_action( 'plugins_loaded', [ $this, 'initialize' ] );
		}
	}

	/**
	 * Initialize the factory
	 *
	 * EDD fires edd_add_email_tags once, the first time anything needs its
	 * tags. Before that the tags wait for it; after it they are handed to
	 * EDD now, and each tag added later goes to EDD as it is added.
	 *
	 * @return void
	 */
	public function initialize(): void {
		if ( ! function_exists( 'EDD' ) ) {
			return;
		}

		if ( did_action( 'edd_add_email_tags' ) ) {
			$this->register_tags();

			return;
		}

		add_action( 'edd_add_email_tags', [ $this, 'register_tags' ] );
	}

	/**
	 * Create a new tag builder
	 *
	 * @param string $tag Tag identifier
	 *
	 * @return TagBuilder
	 */
	public function tag( string $tag ): TagBuilder {
		return new TagBuilder( $this, $tag );
	}

	/**
	 * Add a tag to the factory
	 *
	 * @param EmailTag $tag Email tag instance
	 *
	 * @return self
	 */
	public function add_tag( EmailTag $tag ): self {
		$this->tags[] = $tag;

		if ( $this->live ) {
			$this->register_tags();
		}

		return $this;
	}

	/**
	 * Register all tags with EDD
	 *
	 * Each tag is handed over once, however many times this runs, and from
	 * here on a tag added to the factory is handed over as it is added.
	 *
	 * @return void
	 */
	public function register_tags(): void {
		$this->live = true;

		foreach ( array_slice( $this->tags, $this->sent ) as $tag ) {
			++$this->sent;

			edd_add_email_tag(
				$tag->get_tag(),
				$tag->get_description(),
				$tag->get_callback(),
				$tag->get_label(),
				$tag->get_contexts(),
				$tag->get_recipients()
			);
		}
	}
}
