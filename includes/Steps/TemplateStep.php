<?php

namespace WikiOasis\Spring\Steps;

use MediaWiki\Config\Config;
use MediaWiki\Context\IContextSource;
use StatusValue;
use WikiOasis\Spring\ChangeSet;
use WikiOasis\Spring\ConfigNames;
use WikiOasis\Spring\Labels;
use WikiOasis\Spring\Services\Catalogue;
use WikiOasis\Spring\Services\ImportSources;
use WikiOasis\Spring\Services\StepRegistry;
use WikiOasis\Spring\SpringStep;

class TemplateStep extends SpringStep {

	public function __construct(
		string $id,
		array $config,
		private readonly Catalogue $catalogue,
		private readonly ImportSources $sources,
		private readonly StepRegistry $registry,
		private readonly Config $mainConfig
	) {
		parent::__construct( $id, $config );
	}

	protected function getDefaultComponent(): string {
		return 'spring-template-step';
	}

	public function isAvailable( IContextSource $context ): bool {
		return (bool)$this->getTemplates();
	}

	protected function getStepDefinition( IContextSource $context ): array {
		$options = [];

		foreach ( $this->getTemplates() as $value => $template ) {
			$options[] = [
				'value' => $value,
				'label' => Labels::resolve( $context, $template, 'label', $value ),
				'description' => Labels::optional( $context, $template, 'description' ),
				'icon' => $template['icon'] ?? null,
				'bullets' => $this->getBullets( $context, $template ),
			];
		}

		return [
			'options' => $options,
			'answer' => [ 'template' => $this->getDefaultTemplate() ],
		];
	}

	public function validate( array $answer, IContextSource $context ): StatusValue {
		$name = $answer['template'] ?? null;

		if ( !is_string( $name ) || $name === '' ) {
			if ( $this->getConfigValue( 'required', true ) ) {
				return StatusValue::newFatal( 'spring-error-notemplate' );
			}

			return StatusValue::newGood();
		}

		$template = $this->getTemplates()[$name] ?? null;
		if ( !$template ) {
			return StatusValue::newFatal( 'spring-error-badtemplate', $name );
		}

		$status = StatusValue::newGood();
		foreach ( $this->getDelegatedAnswers( $template ) as $stepId => $stepAnswer ) {
			$step = $this->registry->getStep( $stepId );
			if ( $step ) {
				$status->merge( $step->validate( $stepAnswer, $context ) );
			}
		}

		foreach ( $this->getTemplateImports( $template ) as $key ) {
			if ( !$this->sources->has( $key ) ) {
				$status->fatal( 'spring-error-badimport', $key );
			}
		}

		return $status;
	}

	public function apply( array $answer, ChangeSet $changes, IContextSource $context ): void {
		$name = $answer['template'] ?? null;
		$template = is_string( $name ) ? ( $this->getTemplates()[$name] ?? null ) : null;
		if ( !$template ) {
			return;
		}

		foreach ( $this->getDelegatedAnswers( $template ) as $stepId => $stepAnswer ) {
			$step = $this->registry->getStep( $stepId );
			if ( $step ) {
				$step->apply( $stepAnswer, $changes, $context );
			}
		}

		$extensions = array_values( array_filter(
			(array)( $template['extensions'] ?? [] ),
			static fn ( $key ): bool => is_string( $key )
		) );

		if ( $extensions ) {
			$changes->enableExtensions( $extensions );
		}

		$defaults = $this->getFarmDefaults( $template );
		if ( $defaults ) {
			$changes->enableExtensions( $defaults );
		}

		foreach ( (array)( $template['settings'] ?? [] ) as $variable => $value ) {
			$changes->setSetting( (string)$variable, $value );
		}

		$imports = $this->sources->filterKeys( $this->getTemplateImports( $template ) );
		foreach ( $imports as $key ) {
			$changes->addImport( $key );
		}

		$changes->addNote( $this->getId(), 'spring-note-template', [
			$this->getTitle( $context ),
			Labels::resolve( $context, $template, 'label', $name ),
		] );

		if ( $imports ) {
			$changes->addNote( $this->getId(), 'spring-note-import', [
				$context->getLanguage()->commaList( array_map(
					fn ( string $key ): string => $this->sources->getLabel( $context, $key ),
					$imports
				) ),
				count( $imports ),
			] );
		}
	}

	/**
	 * @return string[]
	 */
	private function getFarmDefaults( array $template ): array {
		if ( !$this->getConfigValue( 'default-extensions', true ) ) {
			return [];
		}

		if ( ( $template['default-extensions'] ?? true ) === false ) {
			return [];
		}

		if ( $template['extensions'] ?? [] ) {
			return [];
		}

		$answers = (array)( $template['answers'] ?? [] );
		foreach ( $answers as $stepId => $answer ) {
			if ( is_array( $answer ) && isset( $answer['items'] ) ) {
				return [];
			}
		}

		return $this->catalogue->getDefaultKeys( Catalogue::KIND_EXTENSIONS );
	}

	/**
	 * @return string[]
	 */
	private function getTemplateImports( array $template ): array {
		$imports = $template['import'] ?? [];

		return array_values( array_unique( array_filter(
			is_array( $imports ) ? $imports : [ $imports ],
			static fn ( $key ): bool => is_string( $key ) && $key !== ''
		) ) );
	}

	/**
	 * @return array Step ID => answer
	 */
	private function getDelegatedAnswers( array $template ): array {
		$ownFlowSteps = $this->getFlowStepsUsingThisStep();
		$answers = [];

		foreach ( (array)( $template['answers'] ?? [] ) as $stepId => $answer ) {
			if ( !is_string( $stepId ) || !is_array( $answer ) ) {
				continue;
			}

			if ( in_array( $stepId, $ownFlowSteps, true ) ) {
				continue;
			}

			$answers[$stepId] = $answer;
		}

		return $answers;
	}

	/**
	 * @return string[]
	 */
	private function getFlowStepsUsingThisStep(): array {
		$steps = [];

		foreach ( array_keys( $this->registry->getFlows() ) as $flow ) {
			$flowSteps = $this->registry->getFlowStepIds( $flow );
			if ( in_array( $this->getId(), $flowSteps, true ) ) {
				$steps = array_merge( $steps, $flowSteps );
			}
		}

		return array_merge(
			$steps,
			$this->registry->getIntroStepIds(),
			$this->registry->getOutroStepIds()
		);
	}

	/**
	 * @return array Template ID => definition
	 */
	private function getTemplates(): array {
		return array_filter(
			(array)$this->mainConfig->get( ConfigNames::Templates ),
			static fn ( $template ): bool => is_array( $template )
		);
	}

	/**
	 * @return ?string[]
	 */
	private function getBullets( IContextSource $context, array $template ): ?array {
		$bullets = [];

		foreach ( (array)( $template['bullets'] ?? [] ) as $bullet ) {
			if ( !is_string( $bullet ) || $bullet === '' ) {
				continue;
			}

			$message = $context->msg( $bullet );
			$bullets[] = $message->exists() ? $message->text() : $bullet;
		}

		return $bullets ?: null;
	}

	private function getDefaultTemplate(): ?string {
		$templates = $this->getTemplates();
		$default = $this->getConfigValue( 'default' );

		return is_string( $default ) && isset( $templates[$default] ) ? $default : null;
	}
}
