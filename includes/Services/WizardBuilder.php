<?php

namespace WikiOasis\Spring\Services;

use MediaWiki\Config\ServiceOptions;
use MediaWiki\Context\IContextSource;
use MediaWiki\Language\LanguageNameUtils;
use MediaWiki\Permissions\Authority;
use WikiOasis\Spring\ConfigNames;
use WikiOasis\Spring\Labels;
use WikiOasis\Spring\OnboardingState;

class WizardBuilder {

	public const CONSTRUCTOR_OPTIONS = [
		ConfigNames::AllowDismiss,
		ConfigNames::AutoOpen,
		ConfigNames::Enabled,
		ConfigNames::HelpUrl,
		ConfigNames::RequiredRight,
		ConfigNames::WizardLanguages,
	];

	public function __construct(
		private readonly LanguageNameUtils $languageNameUtils,
		private readonly StepRegistry $registry,
		private readonly OnboardingStore $store,
		private readonly ServiceOptions $options
	) {
		$options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
	}

	public function isAvailableTo( Authority $authority ): bool {
		if ( !$this->options->get( ConfigNames::Enabled ) ) {
			return false;
		}

		if ( !$authority->getUser()->isNamed() ) {
			return false;
		}

		$right = (string)$this->options->get( ConfigNames::RequiredRight );
		return $right === '' || $authority->isAllowed( $right );
	}

	public function isConfigured(): bool {
		if ( $this->registry->getIntroStepIds() || $this->registry->getOutroStepIds() ) {
			return true;
		}

		foreach ( array_keys( $this->registry->getFlows() ) as $flow ) {
			if ( $this->registry->getFlowStepIds( $flow ) ) {
				return true;
			}
		}

		return false;
	}

	public function shouldAutoOpen( Authority $authority ): bool {
		if ( !$this->options->get( ConfigNames::AutoOpen ) || !$this->isAvailableTo( $authority ) ) {
			return false;
		}

		if ( !$this->isConfigured() ) {
			return false;
		}

		return $this->store->getState()->needsOnboarding();
	}

	public function getState(): OnboardingState {
		return $this->store->getState();
	}

	public function getRequiredRight(): string {
		return (string)$this->options->get( ConfigNames::RequiredRight );
	}

	public function isEnabled(): bool {
		return (bool)$this->options->get( ConfigNames::Enabled );
	}

	/**
	 * @return array The whole wizard, JSON-serialisable and localised
	 */
	public function build( IContextSource $context ): array {
		$definitions = [];
		$flows = [];

		foreach ( $this->registry->getFlows() as $id => $flow ) {
			$steps = $this->availableSteps(
				$context, $this->registry->getFlowStepIds( $id ), $definitions
			);

			if ( !$steps ) {
				continue;
			}

			$flows[] = [
				'id' => $id,
				'label' => Labels::resolve( $context, $flow, 'label', $id ),
				'description' => Labels::optional( $context, $flow, 'description' ),
				'icon' => $flow['icon'] ?? null,
				'steps' => $steps,
			];
		}

		$intro = $this->availableSteps(
			$context, $this->registry->getIntroStepIds(), $definitions
		);
		$outro = $this->availableSteps(
			$context, $this->registry->getOutroStepIds(), $definitions
		);

		return [
			'enabled' => $this->isEnabled(),
			'configured' => $this->isConfigured(),
			'allowdismiss' => (bool)$this->options->get( ConfigNames::AllowDismiss ),
			'helpurl' => (string)$this->options->get( ConfigNames::HelpUrl ),
			'state' => $this->store->getState()->toArray(),
			'flows' => $flows,
			'intro' => $intro,
			'outro' => $outro,
			'steps' => $definitions,
			// Everything above was localised against $context, so a client that wants
			// another language asks for the whole payload again with uselang.
			'language' => $context->getLanguage()->getCode(),
			'languages' => $this->getLanguages(),
		];
	}

	/**
	 * @return array List of [ 'code' => string, 'name' => string ]
	 */
	private function getLanguages(): array {
		$names = $this->languageNameUtils->getLanguageNames(
			LanguageNameUtils::AUTONYMS, LanguageNameUtils::SUPPORTED
		);

		$configured = (array)$this->options->get( ConfigNames::WizardLanguages );
		if ( $configured ) {
			$names = array_intersect_key( $names, array_fill_keys(
				array_filter( $configured, 'is_string' ), true
			) );
		}

		$languages = [];
		foreach ( $names as $code => $name ) {
			$languages[] = [ 'code' => (string)$code, 'name' => (string)$name ];
		}

		return $languages;
	}

	/**
	 * @param IContextSource $context
	 * @param string[] $ids
	 * @param array &$definitions Step ID => definition, added to in place so that
	 *   a step named by two routes is only built once
	 * @return string[] The IDs that survived, in order
	 */
	private function availableSteps(
		IContextSource $context,
		array $ids,
		array &$definitions
	): array {
		$available = [];

		foreach ( $ids as $id ) {
			if ( isset( $definitions[$id] ) ) {
				$available[] = $id;
				continue;
			}

			$step = $this->registry->getStep( $id );
			if ( !$step || !$step->isAvailable( $context ) ) {
				continue;
			}

			$definitions[$id] = $step->getDefinition( $context );
			$available[] = $id;
		}

		return $available;
	}
}
