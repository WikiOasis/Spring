<?php

namespace WikiOasis\Spring\Steps;

use MediaWiki\Context\IContextSource;
use Miraheze\ManageWiki\Helpers\Factories\ModuleFactory;
use StatusValue;
use WikiOasis\Spring\ChangeSet;
use WikiOasis\Spring\Labels;
use WikiOasis\Spring\SpringStep;

class PresetStep extends SpringStep {

	public function __construct(
		string $id,
		array $config,
		private readonly ModuleFactory $moduleFactory
	) {
		parent::__construct( $id, $config );
	}

	protected function getDefaultComponent(): string {
		return 'spring-preset-step';
	}

	/**
	 * @param IContextSource $context @phan-unused-param
	 */
	public function isAvailable( IContextSource $context ): bool {
		foreach ( (array)$this->getConfigValue( 'requires-module', [] ) as $module ) {
			if ( !$this->moduleFactory->isEnabled( (string)$module ) ) {
				return false;
			}
		}

		return (bool)$this->getPresets();
	}

	protected function getStepDefinition( IContextSource $context ): array {
		$options = [];
		foreach ( $this->getPresets() as $value => $preset ) {
			$options[] = [
				'value' => $value,
				'label' => Labels::resolve( $context, $preset, 'label', $value ),
				'description' => Labels::optional( $context, $preset, 'description' ),
				'icon' => $preset['icon'] ?? null,
			];
		}

		return [
			'options' => $options,
			'answer' => [ 'preset' => $this->getDefaultPreset() ],
		];
	}

	/**
	 * @param array $answer
	 * @param IContextSource $context @phan-unused-param
	 */
	public function validate( array $answer, IContextSource $context ): StatusValue {
		$preset = $answer['preset'] ?? null;

		if ( !is_string( $preset ) || $preset === '' ) {
			if ( $this->getConfigValue( 'required', false ) ) {
				return StatusValue::newFatal( 'spring-error-nopreset', $this->getId() );
			}

			return StatusValue::newGood();
		}

		if ( !isset( $this->getPresets()[$preset] ) ) {
			return StatusValue::newFatal( 'spring-error-badpreset', $preset, $this->getId() );
		}

		return StatusValue::newGood();
	}

	public function apply( array $answer, ChangeSet $changes, IContextSource $context ): void {
		$name = $answer['preset'] ?? null;
		$preset = is_string( $name ) ? ( $this->getPresets()[$name] ?? null ) : null;
		if ( !$preset ) {
			return;
		}

		if ( isset( $preset['private'] ) ) {
			$changes->setPrivate( (bool)$preset['private'] );
		}

		foreach ( (array)( $preset['grant'] ?? [] ) as $group => $rights ) {
			$changes->grantRights( (string)$group, (array)$rights );
		}

		foreach ( (array)( $preset['revoke'] ?? [] ) as $group => $rights ) {
			$changes->revokeRights( (string)$group, (array)$rights );
		}

		foreach ( (array)( $preset['assignable-by'] ?? [] ) as $group => $assigners ) {
			$changes->makeAssignable( (string)$group, (array)$assigners );
		}

		foreach ( (array)( $preset['settings'] ?? [] ) as $variable => $value ) {
			$changes->setSetting( (string)$variable, $value );
		}

		$extensions = array_values( array_filter(
			(array)( $preset['extensions'] ?? [] ),
			static fn ( $key ): bool => is_string( $key )
		) );

		if ( $extensions ) {
			$changes->enableExtensions( $extensions );
		}

		$changes->addNote( $this->getId(), 'spring-note-preset', [
			$this->getTitle( $context ),
			Labels::resolve( $context, $preset, 'label', $name ),
		] );
	}

	/**
	 * @return array Preset name => definition
	 */
	private function getPresets(): array {
		return array_filter(
			(array)$this->getConfigValue( 'presets', [] ),
			static fn ( $preset ): bool => is_array( $preset )
		);
	}

	private function getDefaultPreset(): ?string {
		$presets = $this->getPresets();
		$default = $this->getConfigValue( 'default' );

		if ( is_string( $default ) && isset( $presets[$default] ) ) {
			return $default;
		}

		return array_key_first( $presets );
	}
}
