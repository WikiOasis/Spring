<?php

namespace WikiOasis\Spring\Services;

use MediaWiki\Config\ServiceOptions;
use MediaWiki\Context\IContextSource;
use MediaWiki\MainConfigNames;
use MediaWiki\Skin\SkinFactory;
use Miraheze\ManageWiki\ConfigNames as ManageWikiConfigNames;
use Miraheze\ManageWiki\Helpers\Factories\ModuleFactory;
use Miraheze\ManageWiki\Helpers\Factories\RequirementsFactory;
use Miraheze\ManageWiki\Helpers\Requirements;
use WikiOasis\Spring\ConfigNames;

/**
 * The extensions and skins the wizard can offer read from ManageWiki
 */
class Catalogue {

	public const CONSTRUCTOR_OPTIONS = [
		ConfigNames::DefaultExtensions,
		ConfigNames::DefaultSkins,
		ConfigNames::ExtensionSections,
		ConfigNames::HideUnavailable,
		ConfigNames::HighlightedExtensions,
		ConfigNames::HighlightedSkins,
		ConfigNames::SkinDefaultAdd,
		ConfigNames::SkinKeyOverrides,
		ConfigNames::SkinSections,
		ManageWikiConfigNames::Extensions,
		MainConfigNames::DBname,
	];

	public const KIND_EXTENSIONS = 'extensions';

	public const KIND_SKINS = 'skins';

	public function __construct(
		private readonly ModuleFactory $moduleFactory,
		private readonly RequirementsFactory $requirementsFactory,
		private readonly SkinFactory $skinFactory,
		private readonly ServiceOptions $options
	) {
		$options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
	}

	/**
	 * @param IContextSource $context
	 * @param string $kind One of the KIND_ constants
	 * @return array List of items
	 */
	public function getItems( IContextSource $context, string $kind ): array {
		$pinned = $this->getPinnedKeys( $kind );
		$enabled = $this->getEnabledKeys();
		$hideUnavailable = (bool)$this->options->get( ConfigNames::HideUnavailable );

		$items = [];
		foreach ( $this->getEntries( $kind ) as $key => $entry ) {
			$available = $this->isPermitted( $entry, $enabled );
			$isEnabled = in_array( $key, $enabled, true );

			if ( !$available && !$isEnabled && $hideUnavailable ) {
				continue;
			}

			$item = [
				'key' => $key,
				'name' => $this->text( $context, $entry['displayname'] ?? null )
					?? (string)( $entry['name'] ?? $key ),
				'description' => $this->text( $context, $entry['description'] ?? null ),
				'section' => (string)( $entry['section'] ?? '' ),
				'url' => $entry['linkPage'] ?? null,
				'enabled' => $isEnabled,
				'available' => $available,
				'pinned' => in_array( $key, $pinned, true ),
				'requires' => $this->getDependencies( $entry ),
				'conflicts' => $this->getConflict( $entry ),
			];

			if ( $kind === self::KIND_SKINS ) {
				$item['skinkey'] = $this->getSkinKey( $key, $entry );
			}

			$items[$key] = $item;
		}

		return $this->sortItems( $items, $pinned );
	}

	/**
	 * @return string[]
	 */
	public function getKeys( string $kind ): array {
		return array_keys( $this->getEntries( $kind ) );
	}

	/**
	 * @param array $keys
	 * @return string[]
	 */
	public function filterKeys( array $keys, string $kind ): array {
		$known = $this->getKeys( $kind );

		return array_values( array_unique( array_filter(
			$keys,
			static fn ( $key ): bool => is_string( $key ) && in_array( $key, $known, true )
		) ) );
	}

	/**
	 * @param string $kind
	 * @return string[] Pinned keys, in configured order, ignoring any that are
	 *   not entries of this kind
	 */
	public function getPinnedKeys( string $kind ): array {
		$configured = $kind === self::KIND_SKINS
			? $this->options->get( ConfigNames::HighlightedSkins )
			: $this->options->get( ConfigNames::HighlightedExtensions );

		$entries = $this->getEntries( $kind );

		return array_values( array_filter(
			(array)$configured,
			static fn ( $key ): bool => is_string( $key ) && isset( $entries[$key] )
		) );
	}

	/**
	 * @param string $kind One of the KIND_ constants
	 * @return string[] In configured order, ignoring any that are not entries of
	 *   this kind
	 */
	public function getDefaultKeys( string $kind ): array {
		$configured = $kind === self::KIND_SKINS
			? $this->options->get( ConfigNames::DefaultSkins )
			: $this->options->get( ConfigNames::DefaultExtensions );

		$entries = $this->getEntries( $kind );

		return array_values( array_filter(
			(array)$configured,
			static fn ( $key ): bool => is_string( $key ) && isset( $entries[$key] )
		) );
	}

	/**
	 * @return array Skin key => display name
	 */
	public function getSkinOptions( IContextSource $context ): array {
		$options = [];

		foreach ( $this->skinFactory->getInstalledSkins() as $key => $name ) {
			if ( in_array( $key, [ 'apioutput', 'authentication-popup', 'fallback', 'json' ], true ) ) {
				continue;
			}

			$options[$key] = $name;
		}

		foreach ( $this->getItems( $context, self::KIND_SKINS ) as $item ) {
			$options[$item['skinkey']] ??= $item['name'];
		}

		foreach ( $this->getAlwaysAvailableSkinKeys() as $key ) {
			$options[$key] ??= $key;
		}

		asort( $options );
		return $options;
	}

	/**
	 * @return string[]
	 */
	public function getAlwaysAvailableSkinKeys(): array {
		return array_values( array_filter(
			(array)$this->options->get( ConfigNames::SkinDefaultAdd ),
			static fn ( $key ): bool => is_string( $key ) && $key !== ''
		) );
	}

	public function getSkinKey( string $key, ?array $entry = null ): string {
		$overrides = (array)$this->options->get( ConfigNames::SkinKeyOverrides );
		if ( isset( $overrides[$key] ) ) {
			return (string)$overrides[$key];
		}

		$entry ??= $this->getEntries( self::KIND_SKINS )[$key] ?? [];
		$name = (string)( $entry['name'] ?? '' );

		return $name !== '' ? strtolower( $name ) : $key;
	}

	/**
	 * @return array ManageWiki extension key => entry, for one kind
	 */
	private function getEntries( string $kind ): array {
		$skinSections = (array)$this->options->get( ConfigNames::SkinSections );
		$extensionSections = (array)$this->options->get( ConfigNames::ExtensionSections );

		$entries = [];
		foreach ( (array)$this->options->get( ManageWikiConfigNames::Extensions ) as $key => $entry ) {
			if ( !is_string( $key ) || !is_array( $entry ) ) {
				continue;
			}

			$section = (string)( $entry['section'] ?? '' );
			$isSkin = in_array( $section, $skinSections, true );

			if ( $kind === self::KIND_SKINS ) {
				if ( !$isSkin ) {
					continue;
				}
			} else {
				if ( $isSkin ) {
					continue;
				}

				if ( $extensionSections && !in_array( $section, $extensionSections, true ) ) {
					continue;
				}
			}

			$entries[$key] = $entry;
		}

		return $entries;
	}

	/**
	 * @return string[]
	 */
	public function getLiveKeys(): array {
		return $this->getEnabledKeys();
	}

	/** @return string[] */
	private function getEnabledKeys(): array {
		if ( !$this->moduleFactory->isEnabled( 'extensions' ) ) {
			return [];
		}

		return $this->moduleFactory
			->extensions( $this->options->get( MainConfigNames::DBname ) )
			->list();
	}

	/**
	 * @param array $entry
	 * @param string[] $enabled
	 */
	private function isPermitted( array $entry, array $enabled ): bool {
		$requires = $entry['requires'] ?? [];
		unset( $requires['extensions'] );

		if ( !$requires ) {
			return true;
		}

		return $this->getRequirements()->check( $requires, $enabled );
	}

	/**
	 * @return array List of extension keys, or of arrays of alternatives
	 */
	private function getDependencies( array $entry ): array {
		return array_values( (array)( $entry['requires']['extensions'] ?? [] ) );
	}

	private function getConflict( array $entry ): ?string {
		$conflict = $entry['conflicts'] ?? false;
		return is_string( $conflict ) && $conflict !== '' ? $conflict : null;
	}

	/**
	 * @param string[] $keys Every extension and skin the wiki will have
	 * @return array Errors as message key => parameters, the shape ManageWiki uses
	 */
	public function validateSelection( array $keys ): array {
		$entries = $this->getAllEntries();
		$errors = [];
		$reported = [];

		foreach ( $keys as $key ) {
			$entry = $entries[$key] ?? null;
			if ( !$entry ) {
				continue;
			}

			$name = $this->getName( $entries, $key );

			$conflict = $this->getConflict( $entry );
			if ( $conflict !== null && in_array( $conflict, $keys, true ) ) {
				$pair = [ $key, $conflict ];
				sort( $pair );
				$signature = implode( "\n", $pair );

				if ( !isset( $reported[$signature] ) ) {
					$reported[$signature] = true;
					$errors[] = [
						'spring-error-conflict' => [
							$name,
							$this->getName( $entries, $conflict ),
						],
					];
				}
			}

			foreach ( $this->getDependencies( $entry ) as $dependency ) {
				if ( is_array( $dependency ) ) {
					if ( !array_intersect( $dependency, $keys ) ) {
						$errors[] = [
							'spring-error-dependency-any' => [
								$name,
								implode( ', ', array_map(
									fn ( $alternative ): string => $this->getName(
										$entries, (string)$alternative
									),
									$dependency
								) ),
								count( $dependency ),
							],
						];
					}

					continue;
				}

				if ( !in_array( $dependency, $keys, true ) ) {
					$errors[] = [
						'spring-error-dependency' => [
							$name,
							$this->getName( $entries, (string)$dependency ),
						],
					];
				}
			}
		}

		return $errors;
	}

	/**
	 * @param string[] $keys
	 * @return array Key => name
	 */
	public function getNames( array $keys ): array {
		$entries = $this->getAllEntries();
		$names = [];

		foreach ( $keys as $key ) {
			if ( isset( $entries[$key] ) ) {
				$names[$key] = $this->getName( $entries, $key );
			}
		}

		return $names;
	}

	private function getName( array $entries, string $key ): string {
		$name = $entries[$key]['name'] ?? '';
		return is_string( $name ) && $name !== '' ? $name : $key;
	}

	/**
	 * @return array Every entry, of every kind, keyed by ManageWiki key
	 */
	private function getAllEntries(): array {
		return array_filter(
			(array)$this->options->get( ManageWikiConfigNames::Extensions ),
			static fn ( $entry, $key ): bool => is_string( $key ) && is_array( $entry ),
			ARRAY_FILTER_USE_BOTH
		);
	}

	private function getRequirements(): Requirements {
		return $this->requirementsFactory->getRequirements(
			$this->options->get( MainConfigNames::DBname )
		);
	}

	private function text( IContextSource $context, ?string $value ): ?string {
		if ( $value === null || $value === '' ) {
			return null;
		}

		$message = $context->msg( $value );
		return $message->exists() ? $message->text() : $value;
	}

	/**
	 * @param array $items
	 * @param string[] $pinned
	 */
	private function sortItems( array $items, array $pinned ): array {
		$head = [];
		foreach ( $pinned as $key ) {
			if ( isset( $items[$key] ) ) {
				$head[] = $items[$key];
				unset( $items[$key] );
			}
		}

		$tail = array_values( $items );
		usort(
			$tail,
			static fn ( array $a, array $b ): int => strcasecmp( $a['name'], $b['name'] )
		);

		return array_merge( $head, $tail );
	}
}
