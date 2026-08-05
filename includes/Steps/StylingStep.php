<?php

namespace WikiOasis\Spring\Steps;

use MediaWiki\Context\IContextSource;
use Miraheze\ManageWiki\Helpers\Factories\ModuleFactory;
use StatusValue;
use WikiOasis\Spring\ChangeSet;
use WikiOasis\Spring\Labels;
use WikiOasis\Spring\Services\Catalogue;
use WikiOasis\Spring\SpringStep;

class StylingStep extends SpringStep {

	private const TYPES = [ 'skin', 'text', 'url' ];

	public function __construct(
		string $id,
		array $config,
		private readonly Catalogue $catalogue,
		private readonly ModuleFactory $moduleFactory
	) {
		parent::__construct( $id, $config );
	}

	protected function getDefaultComponent(): string {
		return 'spring-styling-step';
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
			$type = $this->getType( $field );
			$current = $this->getCurrentValue( $field );

			$definition = [
				'name' => $name,
				'label' => Labels::resolve( $context, $field, 'label', $name ),
				'help' => Labels::optional( $context, $field, 'help' ),
				'type' => $type,
				'placeholder' => Labels::optional( $context, $field, 'placeholder' ),
				'preview' => (bool)( $field['preview'] ?? false ),
			];

			if ( $type === 'skin' ) {
				$definition['options'] = $this->getSkinOptions( $context );
			}

			$fields[] = $definition;
			$answer[$name] = $current;
		}

		return [
			'fields' => $fields,
			'answer' => $answer,
		];
	}

	public function validate( array $answer, IContextSource $context ): StatusValue {
		$status = StatusValue::newGood();

		foreach ( $this->getFields() as $name => $field ) {
			$value = $answer[$name] ?? null;
			if ( !is_string( $value ) || $value === '' ) {
				continue;
			}

			$type = $this->getType( $field );

			if ( $type === 'url' && !$this->isValidUrl( $value ) ) {
				$status->fatal(
					'spring-error-badurl',
					Labels::resolve( $context, $field, 'label', $name )
				);
				continue;
			}

			if ( $type === 'skin' ) {
				$allowed = array_column( $this->getSkinOptions( $context ), 'value' );
				if ( !in_array( $value, $allowed, true ) ) {
					$status->fatal( 'spring-error-baddefault', $value );
				}
			}
		}

		return $status;
	}

	public function apply( array $answer, ChangeSet $changes, IContextSource $context ): void {
		$written = 0;

		foreach ( $this->getFields() as $name => $field ) {
			$setting = $field['setting'] ?? null;
			$value = $answer[$name] ?? null;

			if ( !is_string( $setting ) || $setting === ''
				|| !is_string( $value ) || $value === ''
			) {
				continue;
			}

			$changes->setSetting( $setting, $value );
			$written++;
		}

		if ( $written ) {
			$changes->addNote( $this->getId(), 'spring-note-styling', [
				$this->getTitle( $context ),
				$written,
			] );
		}
	}

	/**
	 * @return array Field name => definition
	 */
	private function getFields(): array {
		$fields = [];
		foreach ( (array)$this->getConfigValue( 'fields', [] ) as $name => $field ) {
			if ( is_string( $name ) && is_array( $field ) && isset( $field['setting'] ) ) {
				$fields[$name] = $field;
			}
		}

		return $fields;
	}

	private function getType( array $field ): string {
		$type = (string)( $field['type'] ?? 'text' );
		return in_array( $type, self::TYPES, true ) ? $type : 'text';
	}

	private function getCurrentValue( array $field ): string {
		$value = $this->moduleFactory->settingsLocal()->list( (string)$field['setting'] );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * @return array List of [ 'value' => skin key, 'label' => name ]
	 */
	private function getSkinOptions( IContextSource $context ): array {
		$options = [];
		foreach ( $this->catalogue->getSkinOptions( $context ) as $value => $label ) {
			$options[] = [ 'value' => $value, 'label' => $label ];
		}

		return $options;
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
