<?php

namespace WikiOasis\Spring\Steps;

use MediaWiki\Config\Config;
use MediaWiki\Context\IContextSource;
use WikiOasis\Spring\SpringStep;

class WelcomeStep extends SpringStep {

	public function __construct(
		string $id,
		array $config,
		private readonly Config $mainConfig
	) {
		parent::__construct( $id, $config );
	}

	protected function getDefaultComponent(): string {
		return 'spring-welcome-step';
	}

	protected function getStepDefinition( IContextSource $context ): array {
		$body = $this->getConfigValue( 'body-message' );

		return [
			'body' => is_string( $body ) && $body !== ''
				? $this->parseBody( $context, $body )
				: null,
		];
	}

	private function parseBody( IContextSource $context, string $key ): string {
		return $context->msg( $key )->parseAsBlock();
	}
}
