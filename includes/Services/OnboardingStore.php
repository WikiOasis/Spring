<?php

namespace WikiOasis\Spring\Services;

use MediaWiki\Config\ServiceOptions;
use MediaWiki\MainConfigNames;
use Miraheze\ManageWiki\Helpers\Utils\DatabaseUtils;
use Wikimedia\ObjectCache\WANObjectCache;
use WikiOasis\Spring\OnboardingState;

class OnboardingStore {

	public const CONSTRUCTOR_OPTIONS = [
		MainConfigNames::DBname,
	];

	private const TABLE = 'spring_onboarding';

	private const FIELDS = [
		'so_actor',
		'so_answers',
		'so_completed',
		'so_flow',
		'so_state',
		'so_step',
		'so_touched',
	];

	public function __construct(
		private readonly DatabaseUtils $databaseUtils,
		private readonly WANObjectCache $cache,
		private readonly ServiceOptions $options
	) {
		$options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
	}

	public function getLocalDBname(): string {
		return $this->options->get( MainConfigNames::DBname );
	}

	public function getState( ?string $dbname = null ): OnboardingState {
		$dbname ??= $this->getLocalDBname();

		$data = $this->cache->getWithSetCallback(
			$this->makeCacheKey( $dbname ),
			WANObjectCache::TTL_HOUR,
			fn (): array => $this->loadState( $dbname )->toArray()
		);

		return OnboardingState::newFromArray( $data );
	}

	/**
	 * Where every wiki the table knows about has got to. A wiki with no row is left
	 * out rather than returned as pending, so that a caller can tell a wiki that has
	 * been seen apart from one that never has.
	 *
	 * For maintenance that has to decide what to write across a whole farm, where a
	 * lookup per wiki would cost more than the one query it saved. It reads the
	 * primary database and goes around the cache deliberately: a stale answer here
	 * would mean writing over progress that had just been made.
	 *
	 * @return array<string,OnboardingState> Database name => state
	 */
	public function getStates(): array {
		$rows = $this->databaseUtils->getGlobalPrimaryDB()
			->newSelectQueryBuilder()
			->select( array_merge( [ 'so_dbname' ], self::FIELDS ) )
			->from( self::TABLE )
			->caller( __METHOD__ )
			->fetchResultSet();

		$states = [];
		foreach ( $rows as $row ) {
			$states[(string)$row->so_dbname] = OnboardingState::newFromRow( $row );
		}

		return $states;
	}

	public function saveProgress(
		string $actor,
		?string $flow,
		?string $step,
		array $answers,
		?string $dbname = null
	): void {
		$this->upsert( $dbname ?? $this->getLocalDBname(), [
			'so_state' => OnboardingState::IN_PROGRESS,
			'so_flow' => $flow,
			'so_step' => $step,
			'so_answers' => json_encode( $answers ),
			'so_actor' => $actor,
		] );
	}

	public function markCompleted(
		string $actor,
		?string $flow,
		array $answers,
		?string $dbname = null
	): void {
		$dbname ??= $this->getLocalDBname();
		$dbw = $this->databaseUtils->getGlobalPrimaryDB();

		$this->upsert( $dbname, [
			'so_state' => OnboardingState::COMPLETED,
			'so_flow' => $flow,
			'so_step' => null,
			'so_answers' => json_encode( $answers ),
			'so_actor' => $actor,
			'so_completed' => $dbw->timestamp(),
		] );
	}

	public function markDismissed( string $actor, ?string $dbname = null ): void {
		$this->upsert( $dbname ?? $this->getLocalDBname(), [
			'so_state' => OnboardingState::DISMISSED,
			'so_actor' => $actor,
		] );
	}

	public function reset( ?string $dbname = null ): void {
		$dbname ??= $this->getLocalDBname();

		$this->databaseUtils->getGlobalPrimaryDB()
			->newDeleteQueryBuilder()
			->deleteFrom( self::TABLE )
			->where( [ 'so_dbname' => $dbname ] )
			->caller( __METHOD__ )
			->execute();

		$this->purge( $dbname );
	}

	private function loadState( string $dbname ): OnboardingState {
		$row = $this->databaseUtils->getGlobalReplicaDB()
			->newSelectQueryBuilder()
			->select( self::FIELDS )
			->from( self::TABLE )
			->where( [ 'so_dbname' => $dbname ] )
			->caller( __METHOD__ )
			->fetchRow();

		return OnboardingState::newFromRow( $row ?: null );
	}

	private function upsert( string $dbname, array $fields ): void {
		$dbw = $this->databaseUtils->getGlobalPrimaryDB();
		$fields['so_touched'] = $dbw->timestamp();

		$dbw->newInsertQueryBuilder()
			->insertInto( self::TABLE )
			->row( [ 'so_dbname' => $dbname ] + $fields )
			->onDuplicateKeyUpdate()
			->uniqueIndexFields( [ 'so_dbname' ] )
			->set( $fields )
			->caller( __METHOD__ )
			->execute();

		$this->purge( $dbname );
	}

	private function purge( string $dbname ): void {
		$this->cache->delete( $this->makeCacheKey( $dbname ) );
	}

	private function makeCacheKey( string $dbname ): string {
		return $this->cache->makeGlobalKey( 'spring-onboarding', $dbname );
	}
}
