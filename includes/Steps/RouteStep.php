<?php

namespace WikiOasis\Spring\Steps;

use MediaWiki\Context\IContextSource;
use StatusValue;
use WikiOasis\Spring\ChangeSet;
use WikiOasis\Spring\Services\StepRegistry;
use WikiOasis\Spring\SpringStep;

class RouteStep extends SpringStep {

	public function __construct(
		string $id,
		array $config,
		private readonly StepRegistry $registry
	) {
		parent::__construct( $id, $config );
	}

	protected function getDefaultComponent(): string {
		return 'spring-route-step';
	}

	/**
	 * @param IContextSource $context @phan-unused-param
	 */
	public function isAvailable( IContextSource $context ): bool {
		return count( $this->registry->getFlows() ) > 1;
	}

	protected function getStepDefinition( IContextSource $context ): array {
		return [
			'answer' => [ 'flow' => $this->getConfigValue( 'default' ) ],
		];
	}

	/**
	 * @param array $answer
	 * @param IContextSource $context @phan-unused-param
	 */
	public function validate( array $answer, IContextSource $context ): StatusValue {
		$flow = $answer['flow'] ?? null;
		if ( !is_string( $flow ) || $flow === '' ) {
			return StatusValue::newFatal( 'spring-error-noroute' );
		}

		if ( !$this->registry->hasFlow( $flow ) ) {
			return StatusValue::newFatal( 'spring-error-noflow', $flow );
		}

		return StatusValue::newGood();
	}

	/**
	 * @param array $answer @phan-unused-param
	 * @param ChangeSet $changes @phan-unused-param
	 * @param IContextSource $context @phan-unused-param
	 */
	public function apply( array $answer, ChangeSet $changes, IContextSource $context ): void {
	}
}
