<?php

namespace WikiOasis\Spring\Steps;

use MediaWiki\Context\IContextSource;
use Miraheze\ManageWiki\Helpers\Factories\ModuleFactory;
use StatusValue;
use WikiOasis\Spring\ChangeSet;
use WikiOasis\Spring\Services\Catalogue;
use WikiOasis\Spring\SpringStep;

class CatalogueStep extends SpringStep {

	public function __construct(
		string $id,
		array $config,
		private readonly Catalogue $catalogue,
		private readonly ModuleFactory $moduleFactory
	) {
		parent::__construct( $id, $config );
	}

	protected function getDefaultComponent(): string {
		return 'spring-catalogue-step';
	}

	/**
	 * @param IContextSource $context @phan-unused-param
	 */
	public function isAvailable( IContextSource $context ): bool {
		if ( !$this->moduleFactory->isEnabled( 'extensions' ) ) {
			return false;
		}

		return (bool)$this->catalogue->getKeys( $this->getKind() );
	}

	protected function getStepDefinition( IContextSource $context ): array {
		$items = $this->catalogue->getItems( $context, $this->getKind() );

		$enabled = array_values( array_map(
			static fn ( array $item ): string => $item['key'],
			array_filter( $items, static fn ( array $item ): bool => $item['enabled'] )
		) );

		$defaults = $this->getDefaultKeys( $items );

		$definition = [
			'kind' => $this->getKind(),
			'items' => $items,
			'defaults' => $defaults,
			'related' => $this->catalogue->getNames( $this->getRelatedKeys( $items ) ),
			'live' => $this->catalogue->getLiveKeys(),
			'multiple' => (bool)$this->getConfigValue( 'multiple', true ),
			'max' => (int)$this->getConfigValue( 'max', 0 ),
			'answer' => [
				'items' => array_values( array_unique( array_merge( $enabled, $defaults ) ) ),
			],
		];

		$setting = $this->getDefaultSetting();
		if ( $setting !== null ) {
			$definition['defaultsetting'] = $setting;
			$definition['defaultoptions'] = $this->getDefaultOptions( $context );
			$definition['answer']['default'] = $this->getCurrentSetting( $setting );
		}

		return $definition;
	}

	public function validate( array $answer, IContextSource $context ): StatusValue {
		$status = StatusValue::newGood();
		$kind = $this->getKind();

		$selected = $this->catalogue->filterKeys( (array)( $answer['items'] ?? [] ), $kind );

		if ( !$this->getConfigValue( 'multiple', true ) && count( $selected ) > 1 ) {
			$status->fatal( 'spring-error-single', $this->getId() );
		}

		$max = (int)$this->getConfigValue( 'max', 0 );
		if ( $max > 0 && count( $selected ) > $max ) {
			$status->fatal( 'spring-error-toomany', $max );
		}

		$blocked = [];
		foreach ( $this->catalogue->getItems( $context, $kind ) as $item ) {
			if ( in_array( $item['key'], $selected, true )
				&& !$item['available']
				&& !$item['enabled']
			) {
				$blocked[] = $item['name'];
			}
		}

		if ( $blocked ) {
			$status->fatal(
				'spring-error-unavailable',
				$context->getLanguage()->commaList( $blocked ),
				count( $blocked )
			);
		}

		$setting = $this->getDefaultSetting();
		$default = $answer['default'] ?? null;
		if ( $setting !== null && is_string( $default ) && $default !== '' ) {
			$allowed = array_column( $this->getDefaultOptions( $context ), 'value' );
			if ( !in_array( $default, $allowed, true ) ) {
				$status->fatal( 'spring-error-baddefault', $default );
			} elseif ( !$this->ownsDefault( $context, $default, $selected ) ) {
				$status->fatal( 'spring-error-defaultnotselected', $default );
			}
		}

		return $status;
	}

	/**
	 * @param IContextSource $context
	 * @param string $default The value submitted for the step's setting
	 * @param string[] $selected
	 */
	private function ownsDefault(
		IContextSource $context,
		string $default,
		array $selected
	): bool {
		if ( $this->getKind() === Catalogue::KIND_SKINS
			&& in_array( $default, $this->catalogue->getAlwaysAvailableSkinKeys(), true )
		) {
			return true;
		}

		foreach ( $this->catalogue->getItems( $context, $this->getKind() ) as $item ) {
			$owns = $this->getKind() === Catalogue::KIND_SKINS
				? ( $item['skinkey'] ?? $item['key'] ) === $default
				: $item['key'] === $default;

			if ( $owns ) {
				return in_array( $item['key'], $selected, true );
			}
		}

		return true;
	}

	public function apply( array $answer, ChangeSet $changes, IContextSource $context ): void {
		$kind = $this->getKind();
		$selected = $this->catalogue->filterKeys( (array)( $answer['items'] ?? [] ), $kind );

		if ( $selected ) {
			$changes->enableExtensions( $selected );
		}

		if ( $this->getConfigValue( 'exclusive', false ) ) {
			$changes->disableExtensions( array_values( array_diff(
				$this->catalogue->getKeys( $kind ), $selected
			) ) );
		}

		$setting = $this->getDefaultSetting();
		$default = $answer['default'] ?? null;
		if ( $setting !== null && is_string( $default ) && $default !== '' ) {
			$changes->setSetting( $setting, $default );
		}

		$changes->addNote( $this->getId(), 'spring-note-catalogue', [
			$this->getTitle( $context ),
			count( $selected ),
		] );
	}

	/**
	 * @param array $items
	 * @return string[]
	 */
	private function getRelatedKeys( array $items ): array {
		$keys = [];

		foreach ( $items as $item ) {
			foreach ( $item['requires'] as $dependency ) {
				foreach ( (array)$dependency as $key ) {
					$keys[] = (string)$key;
				}
			}

			if ( $item['conflicts'] !== null ) {
				$keys[] = $item['conflicts'];
			}
		}

		return array_values( array_unique( $keys ) );
	}

	/**
	 * @param array $items As returned by Catalogue::getItems(), which is a list
	 * @return string[]
	 */
	private function getDefaultKeys( array $items ): array {
		$configured = $this->getConfigValue( 'defaults' );
		$keys = is_array( $configured )
			? $this->catalogue->filterKeys( $configured, $this->getKind() )
			: $this->catalogue->getDefaultKeys( $this->getKind() );

		$byKey = array_column( $items, null, 'key' );

		return array_values( array_filter(
			$keys,
			static function ( string $key ) use ( $byKey ): bool {
				$item = $byKey[$key] ?? null;
				return $item !== null && ( $item['available'] || $item['enabled'] );
			}
		) );
	}

	private function getKind(): string {
		$kind = (string)$this->getConfigValue( 'kind', Catalogue::KIND_EXTENSIONS );
		return $kind === Catalogue::KIND_SKINS ? Catalogue::KIND_SKINS : Catalogue::KIND_EXTENSIONS;
	}

	private function getDefaultSetting(): ?string {
		$setting = $this->getConfigValue( 'default-setting' );
		if ( !is_string( $setting ) || $setting === '' ) {
			return null;
		}

		return $this->moduleFactory->isEnabled( 'settings' ) ? $setting : null;
	}

	/**
	 * @return array List of [ 'value' => skin key, 'label' => name ]
	 */
	private function getDefaultOptions( IContextSource $context ): array {
		$options = [];

		if ( $this->getKind() === Catalogue::KIND_SKINS ) {
			foreach ( $this->catalogue->getSkinOptions( $context ) as $value => $label ) {
				$options[] = [ 'value' => $value, 'label' => $label ];
			}

			return $options;
		}

		foreach ( $this->catalogue->getItems( $context, $this->getKind() ) as $item ) {
			$options[] = [ 'value' => $item['key'], 'label' => $item['name'] ];
		}

		return $options;
	}

	private function getCurrentSetting( string $setting ): ?string {
		$value = $this->moduleFactory->settingsLocal()->list( $setting );
		return is_string( $value ) && $value !== '' ? $value : null;
	}
}
