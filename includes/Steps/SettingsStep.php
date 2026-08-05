<?php

namespace WikiOasis\Spring\Steps;

use MediaWiki\Config\Config;
use MediaWiki\Context\IContextSource;
use MediaWiki\Logger\LoggerFactory;
use Miraheze\ManageWiki\ConfigNames as ManageWikiConfigNames;
use Miraheze\ManageWiki\Helpers\Factories\ModuleFactory;
use StatusValue;
use WikiOasis\Spring\ChangeSet;
use WikiOasis\Spring\Labels;
use WikiOasis\Spring\SpringStep;

class SettingsStep extends SpringStep {

	private const TYPES = [
		'check' => 'check',
		'integer' => 'integer',
		'language' => 'text',
		'list' => 'list',
		'text' => 'text',
		'timezone' => 'text',
		'url' => 'url',
	];

	private ?array $fields = null;

	public function __construct(
		string $id,
		array $config,
		private readonly ModuleFactory $moduleFactory,
		private readonly Config $mainConfig
	) {
		parent::__construct( $id, $config );
	}

	protected function getDefaultComponent(): string {
		return 'spring-settings-step';
	}

	/**
	 * @param IContextSource $context @phan-unused-param
	 */
	public function isAvailable( IContextSource $context ): bool {
		return $this->moduleFactory->isEnabled( 'settings' ) && (bool)$this->getFields();
	}

	protected function getStepDefinition( IContextSource $context ): array {
		$fields = [];
		$answer = [];

		foreach ( $this->getFields() as $name => $field ) {
			$definition = [
				'name' => $name,
				'label' => Labels::resolve( $context, $field, 'label', $name ),
				'help' => Labels::optional( $context, $field, 'help' ),
				'type' => $field['type'],
			];

			if ( $field['type'] === 'list' ) {
				$definition['options'] = $field['options'];
			}

			$fields[] = $definition;
			$answer[$name] = $field['current'];
		}

		return [
			'fields' => $fields,
			'answer' => $answer,
		];
	}

	public function validate( array $answer, IContextSource $context ): StatusValue {
		$status = StatusValue::newGood();

		foreach ( $this->getFields() as $name => $field ) {
			if ( !array_key_exists( $name, $answer ) ) {
				continue;
			}

			$value = $answer[$name];
			$label = Labels::resolve( $context, $field, 'label', $name );

			switch ( $field['type'] ) {
				case 'check':
					if ( !is_bool( $value ) ) {
						$status->fatal( 'spring-error-badsetting', $label );
					}
					break;

				case 'integer':
					if ( !is_int( $value ) && !( is_string( $value ) && ctype_digit( ltrim( $value, '-' ) ) ) ) {
						$status->fatal( 'spring-error-badsetting', $label );
					}
					break;

				case 'list':
					$allowed = array_column( $field['options'], 'value' );
					if ( !in_array( $value, $allowed, true ) ) {
						$status->fatal( 'spring-error-badsetting', $label );
					}
					break;

				case 'url':
					if ( is_string( $value ) && $value !== '' && !$this->isValidUrl( $value ) ) {
						$status->fatal( 'spring-error-badurl', $label );
					}
					break;

				default:
					if ( !is_string( $value ) ) {
						$status->fatal( 'spring-error-badsetting', $label );
					}
			}
		}

		return $status;
	}

	public function apply( array $answer, ChangeSet $changes, IContextSource $context ): void {
		$written = 0;

		foreach ( $this->getFields() as $name => $field ) {
			if ( !array_key_exists( $name, $answer ) ) {
				continue;
			}

			$value = $this->normalise( $answer[$name], $field['type'] );

			if ( $value === $field['current'] ) {
				continue;
			}

			$changes->setSetting( $name, $value );
			$written++;
		}

		if ( $written ) {
			$changes->addNote( $this->getId(), 'spring-note-settings', [
				$this->getTitle( $context ),
				$written,
			] );
		}
	}

	/**
	 * @return array Setting name => definition, including 'type' and 'current'
	 */
	private function getFields(): array {
		if ( $this->fields !== null ) {
			return $this->fields;
		}

		$configured = (array)$this->getConfigValue( 'settings', [] );
		$known = (array)$this->mainConfig->get( ManageWikiConfigNames::Settings );

		$fields = [];
		foreach ( $configured as $name => $overrides ) {
			if ( is_int( $name ) && is_string( $overrides ) ) {
				$name = $overrides;
				$overrides = [];
			}

			if ( !is_string( $name ) || !is_array( $overrides ) ) {
				continue;
			}

			$definition = $known[$name] ?? null;
			if ( !is_array( $definition ) ) {
				LoggerFactory::getInstance( 'Spring' )->warning(
					"step '{$this->getId()}' names '$name', which is not in "
					. ManageWikiConfigNames::Settings . '.'
				);
				continue;
			}

			$type = self::TYPES[(string)( $definition['type'] ?? '' )] ?? null;
			if ( $type === null ) {
				LoggerFactory::getInstance( 'Spring' )->warning(
					"step '{$this->getId()}' cannot render '$name', whose ManageWiki "
					. "type is '" . ( $definition['type'] ?? '' ) . "'."
				);
				continue;
			}

			$field = $overrides + [
				'label' => (string)( $definition['name'] ?? $name ),
				'help' => $definition['help'] ?? null,
			];

			$field['type'] = $type;
			$field['options'] = $type === 'list' ? $this->getOptions( $definition ) : [];
			$field['current'] = $this->getCurrentValue( $name, $definition, $type );

			$fields[$name] = $field;
		}

		$this->fields = $fields;

		return $fields;
	}

	/**
	 * @return array List of [ 'value' => mixed, 'label' => string ]
	 */
	private function getOptions( array $definition ): array {
		$options = [];

		foreach ( (array)( $definition['options'] ?? [] ) as $label => $value ) {
			$options[] = [ 'value' => $value, 'label' => (string)$label ];
		}

		return $options;
	}

	private function getCurrentValue( string $name, array $definition, string $type ): mixed {
		$value = $this->moduleFactory->settingsLocal()->list( $name );
		$value ??= $definition['overridedefault'] ?? null;

		return $this->normalise( $value, $type );
	}

	private function normalise( mixed $value, string $type ): mixed {
		return match ( $type ) {
			'check' => (bool)$value,
			'integer' => (int)$value,
			'list' => $value,
			default => is_scalar( $value ) ? (string)$value : '',
		};
	}

	private function isValidUrl( string $value ): bool {
		if ( str_starts_with( $value, '//' ) ) {
			$value = "https:$value";
		} elseif ( str_starts_with( $value, '/' ) ) {
			return true;
		}

		return (bool)filter_var( $value, FILTER_VALIDATE_URL );
	}
}
