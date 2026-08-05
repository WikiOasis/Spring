<?php

namespace WikiOasis\Spring\Api;

use MediaWiki\Api\ApiBase;
use MediaWiki\Api\ApiMain;
use MediaWiki\Api\ApiResult;
use Wikimedia\ParamValidator\ParamValidator;
use WikiOasis\Spring\Services\OnboardingManager;

/**
 * The write end of the wizard
 */
class ApiSpringOnboarding extends ApiBase {

	public function __construct(
		ApiMain $main,
		string $moduleName,
		private readonly OnboardingManager $manager
	) {
		parent::__construct( $main, $moduleName );
	}

	public function execute(): void {
		$params = $this->extractRequestParams();
		$action = $params['springaction'];

		// Starting over takes a right of its own, not the one the wizard is offered
		// on.
		if ( $action === 'reset' ) {
			$this->checkUserRightsAny( 'spring-reset' );
		}

		$answers = $this->parseAnswers( $params['answers'] );
		$flow = $params['flow'] !== null && $params['flow'] !== '' ? $params['flow'] : null;

		$result = [ 'result' => 'success', 'springaction' => $action ];

		switch ( $action ) {
			case 'save':
				$status = $this->manager->saveProgress(
					$this->getContext(), $flow, $params['step'], $answers
				);
				break;

			case 'complete':
				$status = $this->manager->complete(
					$this->getContext(), $flow, $answers, (string)$params['reason']
				);

				if ( $status->isGood() ) {
					$notes = $status->getValue();
					if ( is_array( $notes ) && $notes ) {
						// Set on the array rather than on its path in the result:
						// the path does not exist yet, and naming it first would
						// create it, making the single addValue() below fail with a
						// key conflict on 'notes'.
						ApiResult::setIndexedTagName( $notes, 'note' );
						$result['notes'] = $notes;
					}
				}
				break;

			case 'dismiss':
				$status = $this->manager->dismiss( $this->getContext() );
				break;

			default:
				$status = $this->manager->reset( $this->getContext() );
		}

		if ( !$status->isGood() ) {
			$this->dieStatus( $status );
		}

		$this->getResult()->addValue( null, $this->getModuleName(), $result );
	}

	/**
	 * The answers arrive as one JSON object keyed by step ID, since their shape is up
	 * to the steps and a farm's own step can answer with whatever it likes.
	 */
	private function parseAnswers( ?string $json ): array {
		if ( $json === null || $json === '' ) {
			return [];
		}

		$answers = json_decode( $json, true );
		if ( !is_array( $answers ) ) {
			$this->dieWithError( 'spring-error-badanswers', 'badanswers' );
		}

		// A step's answer is always an object.
		return array_filter( $answers, 'is_array' );
	}

	/** @inheritDoc */
	public function isWriteMode(): bool {
		return true;
	}

	/** @inheritDoc */
	public function mustBePosted(): bool {
		return true;
	}

	/** @inheritDoc */
	public function needsToken(): string {
		return 'csrf';
	}

	/** @inheritDoc */
	protected function getAllowedParams(): array {
		return [
			'springaction' => [
				ParamValidator::PARAM_REQUIRED => true,
				ParamValidator::PARAM_TYPE => [ 'complete', 'dismiss', 'reset', 'save' ],
			],
			'flow' => [
				ParamValidator::PARAM_TYPE => 'string',
			],
			'step' => [
				ParamValidator::PARAM_TYPE => 'string',
			],
			'answers' => [
				ParamValidator::PARAM_TYPE => 'text',
			],
			'reason' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
			],
		];
	}

	/** @inheritDoc */
	protected function getExamplesMessages(): array {
		return [
			'action=springonboarding&springaction=dismiss&token=123ABC' =>
				'apihelp-springonboarding-example-dismiss',
			'action=springonboarding&springaction=complete&flow=manual&answers={}&token=123ABC' =>
				'apihelp-springonboarding-example-complete',
		];
	}
}
