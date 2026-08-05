<?php

namespace WikiOasis\Spring\Maintenance;

use MediaWiki\Maintenance\Maintenance;
use Miraheze\CreateWiki\Services\CreateWikiDatabaseUtils;
use WikiOasis\Spring\OnboardingState;
use WikiOasis\Spring\Services\OnboardingStore;

/**
 * Bring spring_onboarding up to date with cw_wikis, so the wizard stops offering
 * itself on wikis that existed before onboarding
 */
class BackfillOnboardingState extends Maintenance {

	private CreateWikiDatabaseUtils $databaseUtils;

	private OnboardingStore $store;

	public function __construct() {
		parent::__construct();

		$this->addDescription(
			'Record every wiki in cw_wikis as having dismissed onboarding'
		);

		$this->addOption(
			'actor',
			'The name recorded against the wikis this settles, which Special:Spring shows ' .
			'as having dismissed the wizard. Default: "Maintenance script".',
			false,
			true
		);
		$this->addOption(
			'unfinished',
			'Also settle wikis that started the wizard and never finished it, discarding how ' .
			'far they had got. They are left alone otherwise, so that a run somebody is ' .
			'part-way through keeps its place.'
		);
		$this->addOption( 'dry-run', 'Report what would be recorded and write nothing.' );

		$this->setBatchSize( 100 );
		$this->requireExtension( 'Spring' );
		$this->requireExtension( 'CreateWiki' );
	}

	private function initServices(): void {
		$services = $this->getServiceContainer();
		$this->databaseUtils = $services->get( 'CreateWikiDatabaseUtils' );
		$this->store = $services->get( 'SpringOnboardingStore' );
	}

	public function execute(): void {
		$this->initServices();

		$actor = (string)$this->getOption( 'actor', 'Maintenance script' );
		$unfinished = $this->hasOption( 'unfinished' );
		$dryRun = $this->hasOption( 'dry-run' );

		$known = $this->store->getStates();

		$dismissed = 0;
		$already = 0;
		$held = 0;

		foreach ( $this->getDBnames() as $dbname ) {
			$current = $known[$dbname] ?? null;

			if ( $current && !$current->needsOnboarding() ) {
				$already++;
				continue;
			}

			if ( $current?->getState() === OnboardingState::IN_PROGRESS && !$unfinished ) {
				$this->output(
					"$dbname: part-way through the wizard, left alone " .
					"(--unfinished settles it anyway)\n"
				);
				$held++;
				continue;
			}

			if ( $dryRun ) {
				$this->output( "$dbname: would record dismissed\n" );
				$dismissed++;
				continue;
			}

			$this->store->markDismissed( $actor, $dbname );
			$this->output( "$dbname: recorded dismissed\n" );

			if ( ++$dismissed % $this->getBatchSize() === 0 ) {
				$this->waitForReplication();
			}
		}

		$verb = $dryRun ? 'Would record' : 'Recorded';
		$this->output(
			"\n$verb $dismissed wiki(s) as dismissed; " .
			"$already settled already, $held left part-way through.\n"
		);
	}

	/**
	 * @return string[] Every wiki the farm has, deleted ones aside: the wizard cannot
	 *   be offered on a wiki that is gone
	 */
	private function getDBnames(): array {
		return $this->databaseUtils->getGlobalReplicaDB()
			->newSelectQueryBuilder()
			->select( 'wiki_dbname' )
			->from( 'cw_wikis' )
			->where( [ 'wiki_deleted' => 0 ] )
			->caller( __METHOD__ )
			->fetchFieldValues();
	}
}

// @codeCoverageIgnoreStart
return BackfillOnboardingState::class;
// @codeCoverageIgnoreEnd
