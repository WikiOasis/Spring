<?php

namespace WikiOasis\Spring\Jobs;

use ImportStreamSource;
use MediaWiki\JobQueue\Job;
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
		private readonly WikiImporterFactory $importerFactory
	) {
		parent::__construct( self::JOB_NAME, $params );

		$this->removeDuplicates = true;
	}

	/** @inheritDoc */
	public function run(): bool {
		$key = (string)( $this->params['source'] ?? '' );
		$logger = LoggerFactory::getInstance( 'Spring' );

		$source = $this->sources->get( $key );
		if ( $source === null ) {
			$logger->error( 'No import source {key} in ' . ConfigNames::ImportSources, [
				'key' => $key,
			] );
			return true;
		}

		$file = $this->sources->resolveFile( $key );
		if ( $file === null ) {
			$logger->error( 'Import source {key} does not resolve to a readable file', [
				'key' => $key,
				'file' => $source['file'] ?? null,
			] );
			return true;
		}

		$performerName = (string)( $this->params['performer'] ?? '' );
		$performer = $this->userFactory->newFromName( $performerName );
		if ( !$performer || !$performer->isRegistered() ) {
			$logger->error( 'The account that ran the wizard, {user}, no longer exists', [
				'user' => $performerName,
			] );
			return true;
		}

		$status = ImportStreamSource::newFromFile( $file );
		if ( !$status->isGood() ) {
			$logger->error( 'Could not open {file} for import', [ 'file' => $file ] );
			return true;
		}

		try {
			$this->importerFactory
				->getWikiImporter( $status->getValue(), $performer )
				->doImport();
		} catch ( DBError $e ) {
			// Let the job runner roll back and retry: swallowing this leaves the
			// transaction poisoned and the import silently half-done.
			throw $e;
		} catch ( Throwable $e ) {
			$logger->error( 'Import of {key} failed: {message}', [
				'key' => $key,
				'message' => $e->getMessage(),
				'exception' => $e,
			] );
			return true;
		}

		$this->log( $key, $source, $performer );

		return true;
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
