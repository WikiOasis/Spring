<?php

namespace WikiOasis\Spring\HookHandlers;

use MediaWiki\Output\Hook\BeforePageDisplayHook;
use WikiOasis\Spring\Services\WizardBuilder;

class Main implements BeforePageDisplayHook {

	public function __construct(
		private readonly WizardBuilder $builder
	) {
	}

	/**
	 * @inheritDoc
	 *
	 * Runs on every page to see if bureaucrat has permission for it to popup
	 */
	public function onBeforePageDisplay( $out, $skin ): void {
		if ( $out->getActionName() !== 'view' || $out->isPrintable() ) {
			return;
		}

		$title = $out->getTitle();
		if ( $title && $title->isSpecial( 'Spring' ) ) {
			return;
		}

		if ( !$this->builder->shouldAutoOpen( $out->getAuthority() ) ) {
			return;
		}

		$out->addModuleStyles( [ 'ext.spring.styles' ] );
		$out->addModules( [ 'ext.spring.wizard' ] );
		$out->addJsConfigVars( 'wgSpringOnboarding', [
			'autoopen' => true,
			'special' => false,
		] );
	}
}
