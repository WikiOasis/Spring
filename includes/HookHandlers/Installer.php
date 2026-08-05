<?php

namespace WikiOasis\Spring\HookHandlers;

use MediaWiki\Installer\Hook\LoadExtensionSchemaUpdatesHook;

class Installer implements LoadExtensionSchemaUpdatesHook {

	/**
	 * @inheritDoc
	 * @codeCoverageIgnore
	 *
	 * Onboarding progress goes into global database for simplicity sake
	 */
	public function onLoadExtensionSchemaUpdates( $updater ) {
		$dir = __DIR__ . '/../../sql';

		$updater->addExtensionUpdateOnVirtualDomain( [
			'virtual-managewiki',
			'addTable',
			'spring_onboarding',
			"$dir/spring_onboarding.sql",
			true,
		] );
	}
}
