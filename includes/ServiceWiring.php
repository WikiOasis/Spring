<?php

use MediaWiki\Config\Config;
use MediaWiki\Config\ServiceOptions;
use MediaWiki\MediaWikiServices;
use WikiOasis\Spring\Services\Catalogue;
use WikiOasis\Spring\Services\ChangeApplicator;
use WikiOasis\Spring\Services\ImportSources;
use WikiOasis\Spring\Services\OnboardingManager;
use WikiOasis\Spring\Services\OnboardingStore;
use WikiOasis\Spring\Services\StepRegistry;
use WikiOasis\Spring\Services\WizardBuilder;

return [
	'SpringCatalogue' => static function ( MediaWikiServices $services ): Catalogue {
		return new Catalogue(
			$services->get( 'ManageWikiModuleFactory' ),
			$services->get( 'ManageWikiRequirementsFactory' ),
			$services->getSkinFactory(),
			new ServiceOptions(
				Catalogue::CONSTRUCTOR_OPTIONS,
				$services->getMainConfig()
			)
		);
	},
	'SpringChangeApplicator' => static function ( MediaWikiServices $services ): ChangeApplicator {
		return new ChangeApplicator(
			$services->get( 'SpringCatalogue' ),
			$services->get( 'ManageWikiModuleFactory' ),
			new ServiceOptions(
				ChangeApplicator::CONSTRUCTOR_OPTIONS,
				$services->getMainConfig()
			)
		);
	},
	'SpringConfig' => static function ( MediaWikiServices $services ): Config {
		return $services->getConfigFactory()->makeConfig( 'Spring' );
	},
	'SpringImportSources' => static function ( MediaWikiServices $services ): ImportSources {
		// The whole config rather than a snapshot: the path boundary has to be
		// judged as configuration is when a job runs, not when the service was
		// built.
		return new ImportSources( $services->getMainConfig() );
	},
	'SpringOnboardingManager' => static function ( MediaWikiServices $services ): OnboardingManager {
		return new OnboardingManager(
			$services->get( 'SpringChangeApplicator' ),
			$services->getJobQueueGroup(),
			$services->get( 'SpringStepRegistry' ),
			$services->get( 'SpringOnboardingStore' ),
			$services->get( 'SpringWizardBuilder' ),
			new ServiceOptions(
				OnboardingManager::CONSTRUCTOR_OPTIONS,
				$services->getMainConfig()
			)
		);
	},
	'SpringOnboardingStore' => static function ( MediaWikiServices $services ): OnboardingStore {
		return new OnboardingStore(
			$services->get( 'ManageWikiDatabaseUtils' ),
			$services->getMainWANObjectCache(),
			new ServiceOptions(
				OnboardingStore::CONSTRUCTOR_OPTIONS,
				$services->getMainConfig()
			)
		);
	},
	'SpringStepRegistry' => static function ( MediaWikiServices $services ): StepRegistry {
		return new StepRegistry(
			$services->getObjectFactory(),
			new ServiceOptions(
				StepRegistry::CONSTRUCTOR_OPTIONS,
				$services->getMainConfig()
			)
		);
	},
	'SpringWizardBuilder' => static function ( MediaWikiServices $services ): WizardBuilder {
		return new WizardBuilder(
			$services->getLanguageNameUtils(),
			$services->get( 'SpringStepRegistry' ),
			$services->get( 'SpringOnboardingStore' ),
			new ServiceOptions(
				WizardBuilder::CONSTRUCTOR_OPTIONS,
				$services->getMainConfig()
			)
		);
	},
];
