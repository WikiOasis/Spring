<?php

namespace WikiOasis\Spring\Api;

use MediaWiki\Api\ApiQuery;
use MediaWiki\Api\ApiQueryBase;
use WikiOasis\Spring\Services\WizardBuilder;

/**
 * The wizard builder
 */
class ApiQuerySpringWizard extends ApiQueryBase {

	public function __construct(
		ApiQuery $query,
		string $moduleName,
		private readonly WizardBuilder $builder
	) {
		parent::__construct( $query, $moduleName, 'spw' );
	}

	public function execute(): void {
		if ( !$this->builder->isAvailableTo( $this->getAuthority() ) ) {
			$this->dieWithError( 'spring-error-permission', 'permissiondenied' );
		}

		$wizard = $this->builder->build( $this->getContext() );

		$result = $this->getResult();
		$path = [ 'query', $this->getModuleName() ];

		$result->addValue( $path, 'enabled', $wizard['enabled'] );
		$result->addValue( $path, 'configured', $wizard['configured'] );
		$result->addValue( $path, 'allowdismiss', $wizard['allowdismiss'] );
		$result->addValue( $path, 'helpurl', $wizard['helpurl'] );
		$result->addValue( $path, 'state', $wizard['state'] );
		$result->addValue( $path, 'intro', $wizard['intro'] );
		$result->addValue( $path, 'outro', $wizard['outro'] );
		$result->addValue( $path, 'flows', $wizard['flows'] );
		$result->addValue( $path, 'steps', $wizard['steps'] );

		$result->addValue( $path, 'language', $wizard['language'] );
		$result->addValue( $path, 'languages', $wizard['languages'] );

		$result->addIndexedTagName( array_merge( $path, [ 'flows' ] ), 'flow' );
		$result->addIndexedTagName( array_merge( $path, [ 'intro' ] ), 'step' );
		$result->addIndexedTagName( array_merge( $path, [ 'languages' ] ), 'language' );
		$result->addIndexedTagName( array_merge( $path, [ 'outro' ] ), 'step' );
	}

	/** @inheritDoc */
	public function getCacheMode( $params ): string {
		return 'private';
	}

	/** @inheritDoc */
	protected function getAllowedParams(): array {
		return [];
	}

	/** @inheritDoc */
	protected function getExamplesMessages(): array {
		return [
			'action=query&list=springwizard' =>
				'apihelp-query+springwizard-example',
		];
	}
}
