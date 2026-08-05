<?php

namespace WikiOasis\Spring\Specials;

use MediaWiki\Exception\PermissionsError;
use MediaWiki\Html\Html;
use MediaWiki\SpecialPage\SpecialPage;
use WikiOasis\Spring\OnboardingState;
use WikiOasis\Spring\Services\OnboardingStore;
use WikiOasis\Spring\Services\WizardBuilder;

class SpecialSpring extends SpecialPage {

	public function __construct(
		private readonly OnboardingStore $store,
		private readonly WizardBuilder $builder
	) {
		parent::__construct( 'Spring' );
	}

	/**
	 * @param ?string $par @phan-unused-param
	 */
	public function execute( $par ): void {
		$this->setHeaders();
		$this->outputHeader();

		$out = $this->getOutput();
		$out->addModuleStyles( [ 'ext.spring.styles' ] );

		if ( !$this->builder->isEnabled() ) {
			$out->addHTML( Html::noticeBox(
				$this->msg( 'spring-disabled' )->parse(), 'ext-spring-notice'
			) );
			return;
		}

		if ( !$this->builder->isAvailableTo( $this->getAuthority() ) ) {
			throw new PermissionsError( $this->builder->getRequiredRight() ?: 'read' );
		}

		if ( !$this->builder->isConfigured() ) {
			$out->addHTML( Html::noticeBox(
				$this->msg( 'spring-notconfigured' )->parse(), 'ext-spring-notice'
			) );
			return;
		}

		$state = $this->store->getState();

		$out->addHTML( $this->buildSummary( $state ) );
		$out->addModules( [ 'ext.spring.wizard' ] );
		$out->addJsConfigVars( 'wgSpringOnboarding', [
			'autoopen' => $state->needsOnboarding(),
			'special' => true,
			'canreset' => $this->getAuthority()->isAllowed( 'spring-reset' ),
		] );

		$out->addHTML(
			Html::rawElement( 'div', [ 'id' => 'ext-spring-app' ], '' ) .
			Html::rawElement( 'noscript', [],
				Html::element( 'p', [ 'class' => 'ext-spring-nojs' ],
					$this->msg( 'spring-nojs' )->text()
				)
			)
		);
	}

	private function buildSummary( OnboardingState $state ): string {
		$intro = Html::rawElement( 'p', [ 'class' => 'ext-spring-intro' ],
			$this->msg( 'spring-summary-intro' )->parse()
		);

		$message = match ( $state->getState() ) {
			OnboardingState::COMPLETED => $this->msg(
				'spring-summary-completed',
				$state->getActor() ?? '',
				$this->getLanguage()->userTimeAndDate(
					$state->getCompleted() ?? $state->getTouched() ?? wfTimestampNow(),
					$this->getUser()
				)
			),
			OnboardingState::DISMISSED => $this->msg(
				'spring-summary-dismissed', $state->getActor() ?? ''
			),
			OnboardingState::IN_PROGRESS => $this->msg(
				'spring-summary-inprogress', $state->getActor() ?? ''
			),
			default => $this->msg( 'spring-summary-pending' ),
		};

		return $intro . Html::rawElement( 'div', [ 'class' => 'ext-spring-state' ],
			$message->parse()
		);
	}

	/** @inheritDoc */
	protected function getGroupName(): string {
		return 'wiki';
	}

	/** @inheritDoc */
	public function doesWrites(): bool {
		return true;
	}
}
