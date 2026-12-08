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
		// OutputPage::isPrintable() is hard-deprecated in 1.47 (always false, warns),
		// so check the request directly, as core did before.
		if (
			$out->getActionName() !== 'view' ||
			$out->getRequest()->getRawVal( 'printable' ) === 'yes'
		) {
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
