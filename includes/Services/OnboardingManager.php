<?php

namespace WikiOasis\Spring\Services;

use MediaWiki\Config\ServiceOptions;
use MediaWiki\Context\IContextSource;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\JobQueue\JobQueueGroup;
use MediaWiki\JobQueue\JobSpecification;
use MediaWiki\Logging\ManualLogEntry;
use MediaWiki\SpecialPage\SpecialPage;
use StatusValue;
use WikiOasis\Spring\ChangeSet;
use WikiOasis\Spring\ConfigNames;
use WikiOasis\Spring\Jobs\SpringImportJob;

class OnboardingManager {

	public const CONSTRUCTOR_OPTIONS = [
		ConfigNames::AllowDismiss,
	];

	public function __construct(
		private readonly ChangeApplicator $applicator,
		private readonly JobQueueGroup $jobQueueGroup,
		private readonly StepRegistry $registry,
		private readonly OnboardingStore $store,
		private readonly WizardBuilder $builder,
		private readonly ServiceOptions $options
	) {
		$options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
	}

	public function saveProgress(
		IContextSource $context,
		?string $flow,
		?string $step,
		array $answers
	): StatusValue {
		$status = $this->checkAvailable( $context );
		if ( !$status->isGood() ) {
			return $status;
		}

		if ( $flow !== null && !$this->registry->hasFlow( $flow ) ) {
			return StatusValue::newFatal( 'spring-error-noflow', $flow );
		}

		$this->store->saveProgress(
			$context->getUser()->getName(), $flow, $step, $answers
		);

		return StatusValue::newGood();
	}

	/**
	 * @param IContextSource $context
	 * @param ?string $flow
	 * @param array $answers
	 * @param string $reason Written to the ManageWiki log entries
	 * @return StatusValue On success, the value is a list of localised notes
	 *   describing what was done
	 */
	public function complete(
		IContextSource $context,
		?string $flow,
		array $answers,
		string $reason
	): StatusValue {
		$status = $this->checkAvailable( $context );
		if ( !$status->isGood() ) {
			return $status;
		}

		if ( $flow !== null && !$this->registry->hasFlow( $flow ) ) {
			return StatusValue::newFatal( 'spring-error-noflow', $flow );
		}

		$pending = [];
		foreach ( $this->registry->getStepIds( $flow ) as $id ) {
			$step = $this->registry->getStep( $id );
			if ( !$step || !$step->isAvailable( $context ) ) {
				continue;
			}

			$answer = (array)( $answers[$id] ?? [] );
			$status->merge( $step->validate( $answer, $context ) );
			$pending[] = [ $step, $answer ];
		}

		if ( !$status->isGood() ) {
			return $status;
		}

		$changes = new ChangeSet();
		foreach ( $pending as [ $step, $answer ] ) {
			$step->apply( $answer, $changes, $context );
		}

		$status->merge( $this->applicator->apply(
			$changes, $context, $this->store->getLocalDBname(), $reason
		) );

		if ( !$status->isGood() ) {
			return $status;
		}

		$this->runPostCommit( $changes );
		$this->queueImports( $changes, $context );

		$this->store->markCompleted( $context->getUser()->getName(), $flow, $answers );
		$this->log( $context, 'complete', [
			'4::flow' => $flow ?? '',
		] );

		$status->setResult( true, $this->localiseNotes( $context, $changes ) );
		return $status;
	}

	/**
	 * @param ChangeSet $changes
	 */
	private function runPostCommit( ChangeSet $changes ): void {
		foreach ( $changes->getPostCommitCallbacks() as $callback ) {
			DeferredUpdates::addCallableUpdate( $callback );
		}
	}

	private function queueImports( ChangeSet $changes, IContextSource $context ): void {
		$imports = $changes->getImports();
		if ( !$imports ) {
			return;
		}

		$jobs = [];
		foreach ( $imports as $key ) {
			$jobs[] = new JobSpecification( SpringImportJob::JOB_NAME, [
				'source' => $key,
				'performer' => $context->getUser()->getName(),
			], [ 'removeDuplicates' => true ] );
		}

		$this->jobQueueGroup->push( $jobs );
	}

	/**
	 * Stops the wizard offering itself without it having been finished. Recorded
	 * against the wiki, so it stops for everyone who could have run it.
	 */
	public function dismiss( IContextSource $context ): StatusValue {
		$status = $this->checkAvailable( $context );
		if ( !$status->isGood() ) {
			return $status;
		}

		if ( !$this->options->get( ConfigNames::AllowDismiss ) ) {
			return StatusValue::newFatal( 'spring-error-nodismiss' );
		}

		$this->store->markDismissed( $context->getUser()->getName() );
		$this->log( $context, 'dismiss' );

		return StatusValue::newGood();
	}

	/**
	 * Forgets that the wizard was ever run, so that it is offered again. What it
	 * configured is left in place; undoing that is Special:ManageWiki's job.
	 */
	public function reset( IContextSource $context ): StatusValue {
		$this->store->reset();
		$this->log( $context, 'reset' );

		return StatusValue::newGood();
	}

	private function checkAvailable( IContextSource $context ): StatusValue {
		if ( !$this->builder->isAvailableTo( $context->getAuthority() ) ) {
			return StatusValue::newFatal( 'spring-error-permission' );
		}

		return StatusValue::newGood();
	}

	/**
	 * @return string[] The notes the steps left, localised
	 */
	private function localiseNotes( IContextSource $context, ChangeSet $changes ): array {
		$notes = [];
		foreach ( $changes->getNotes() as $note ) {
			$notes[] = $context->msg( $note['key'], ...$note['params'] )->text();
		}

		return $notes;
	}

	private function log( IContextSource $context, string $action, array $parameters = [] ): void {
		$logEntry = new ManualLogEntry( 'spring', $action );
		$logEntry->setPerformer( $context->getUser() );
		$logEntry->setTarget( SpecialPage::getTitleFor( 'Spring' ) );
		$logEntry->setParameters( $parameters );
		$logEntry->publish( $logEntry->insert() );
	}
}
