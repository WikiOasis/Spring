<?php

namespace WikiOasis\Spring\Steps;

use MediaWiki\Config\Config;
use MediaWiki\Context\IContextSource;
use MediaWiki\MainConfigNames;
use MediaWiki\Title\TitleFactory;
use WikiOasis\Spring\ChangeSet;
use WikiOasis\Spring\ConfigNames;
use WikiOasis\Spring\Labels;
use WikiOasis\Spring\SpringStep;

class ShareStep extends SpringStep {

	public function __construct(
		string $id,
		array $config,
		private readonly Config $mainConfig,
		private readonly TitleFactory $titleFactory
	) {
		parent::__construct( $id, $config );
	}

	protected function getDefaultComponent(): string {
		return 'spring-share-step';
	}

	public function isAvailable( IContextSource $context ): bool {
		return (bool)$this->getPlatforms();
	}

	protected function getStepDefinition( IContextSource $context ): array {
		$sitename = (string)$this->mainConfig->get( MainConfigNames::Sitename );
		$url = $this->getShareUrl();
		$text = $this->getShareText( $context, $sitename, $url );

		$platforms = [];
		foreach ( $this->getPlatforms() as $id => $platform ) {
			$template = (string)( $platform['url'] ?? '' );
			if ( $template === '' ) {
				continue;
			}

			$platforms[] = [
				'id' => $id,
				'label' => Labels::resolve( $context, $platform, 'label', $id ),
				'icon' => $platform['icon'] ?? null,
				'url' => $this->buildUrl( $template, $url, $text, $sitename ),
			];
		}

		return [
			'sitename' => $sitename,
			'url' => $url,
			'text' => $text,
			'platforms' => $platforms,
		];
	}

	/**
	 * @param array $answer @phan-unused-param
	 * @param ChangeSet $changes @phan-unused-param
	 * @param IContextSource $context @phan-unused-param
	 */
	public function apply( array $answer, ChangeSet $changes, IContextSource $context ): void {
	}

	/**
	 * @return array Platform ID => definition
	 */
	private function getPlatforms(): array {
		return array_filter(
			(array)$this->mainConfig->get( ConfigNames::SharePlatforms ),
			static fn ( $platform ): bool => is_array( $platform )
		);
	}

	private function getShareUrl(): string {
		$configured = (string)$this->mainConfig->get( ConfigNames::ShareUrl );
		if ( $configured !== '' ) {
			return $configured;
		}

		return $this->titleFactory->newMainPage()->getFullURL();
	}

	private function getShareText( IContextSource $context, string $sitename, string $url ): string {
		$key = $this->getConfigValue( 'text-message' );
		if ( !is_string( $key ) || $key === '' ) {
			$key = 'spring-share-text';
		}

		return $context->msg( $key, $sitename, $url )->text();
	}

	private function buildUrl(
		string $template,
		string $url,
		string $text,
		string $sitename
	): string {
		return strtr( $template, [
			'{url}' => rawurlencode( $url ),
			'{text}' => rawurlencode( $text ),
			'{sitename}' => rawurlencode( $sitename ),
		] );
	}
}
