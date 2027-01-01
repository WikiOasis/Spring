<?php

namespace WikiOasis\Spring\Jobs;

use ImportStreamSource;
use MediaWiki\JobQueue\Job;
use MediaWiki\JobQueue\JobQueueGroup;
use MediaWiki\JobQueue\JobSpecification;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\Logging\ManualLogEntry;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\User\UserFactory;
use MediaWiki\User\UserIdentity;
use Throwable;
use WikiImporterFactory;
use Wikimedia\Rdbms\DBError;
use WikiOasis\Spring\ConfigNames;
use WikiOasis\Spring\Services\ImportSources;

/**
 * Imports an XML file async after wizard finish
 */
class SpringImportJob extends Job {

	public const JOB_NAME = 'springImport';

	public function __construct(
		array $params,
		private readonly ImportSources $sources,
		private readonly UserFactory $userFactory,
		private readonly WikiImporterFactory $importerFactory,
		private readonly JobQueueGroup $jobQueueGroup
	) {
		parent::__construct( self::JOB_NAME, $params );

		$this->removeDuplicates = true;
	}

	/**
	 * @param string[] $sources Source keys, imported one after another
	 * @param string $performer
	 */
	public static function newSpecification( array $sources, string $performer ): JobSpecification {
		return new JobSpecification( self::JOB_NAME, [
			'source' => array_shift( $sources ),
			'remaining' => array_values( $sources ),
			'performer' => $performer,
		], [ 'removeDuplicates' => true ] );
	}

	/** @inheritDoc */
	public function run(): bool {
		$this->import();

		$remaining = $this->params['remaining'] ?? [];
		if ( $remaining ) {
			$next = self::newSpecification( $remaining, $this->params['performer'] );
			$this->addTeardownCallback( function ( ?bool $status ) use ( $next ): void {
				if ( $status ) {
					$this->jobQueueGroup->push( $next );
				}
			} );
		}

		return true;
	}

	private function import(): void {
		$key = (string)( $this->params['source'] ?? '' );
		$logger = LoggerFactory::getInstance( 'Spring' );

		$source = $this->sources->get( $key );
		if ( $source === null ) {
			$logger->error( 'No import source {key} in ' . ConfigNames::ImportSources, [
				'key' => $key,
			] );
			return;
		}

		$file = $this->sources->resolveFile( $key );
		if ( $file === null ) {
			$logger->error( 'Import source {key} does not resolve to a readable file', [
				'key' => $key,
				'file' => $source['file'] ?? null,
			] );
			return;
		}

		$performerName = (string)( $this->params['performer'] ?? '' );
		$performer = $this->userFactory->newFromName( $performerName );
		if ( !$performer || !$performer->isRegistered() ) {
			$logger->error( 'The account that ran the wizard, {user}, no longer exists', [
				'user' => $performerName,
			] );
			return;
		}

		$status = ImportStreamSource::newFromFile( $file );
		if ( !$status->isGood() ) {
			$logger->error( 'Could not open {file} for import', [ 'file' => $file ] );
			return;
		}

		try {
			$this->importerFactory
				->getWikiImporter( $status->getValue(), $performer )
				->doImport();
		} catch ( DBError $e ) {
			throw $e;
		} catch ( Throwable $e ) {
			$logger->error( 'Import of {key} failed: {message}', [
				'key' => $key,
				'message' => $e->getMessage(),
				'exception' => $e,
			] );
			return;
		}

		$this->log( $key, $source, $performer );
	}

	private function log( string $key, array $source, UserIdentity $performer ): void {
		$logEntry = new ManualLogEntry( 'spring', 'import' );
		$logEntry->setPerformer( $performer );
		$logEntry->setTarget( SpecialPage::getTitleFor( 'Spring' ) );
		$logEntry->setParameters( [
			'4::source' => $key,
			'5::sourcelabel' => (string)( $source['label'] ?? $key ),
		] );
		$logEntry->publish( $logEntry->insert() );
	}
}
