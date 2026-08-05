<?php

namespace WikiOasis\Spring\Steps;

use MediaWiki\Context\IContextSource;
use MediaWiki\Title\TitleFactory;
use WikiOasis\Spring\Labels;
use WikiOasis\Spring\SpringStep;

class NextStepsStep extends SpringStep {

	public function __construct(
		string $id,
		array $config,
		private readonly TitleFactory $titleFactory
	) {
		parent::__construct( $id, $config );
	}

	protected function getDefaultComponent(): string {
		return 'spring-nextsteps-step';
	}

	/**
	 * @param IContextSource $context @phan-unused-param
	 */
	public function isAvailable( IContextSource $context ): bool {
		return (bool)$this->getConfiguredItems();
	}

	protected function getStepDefinition( IContextSource $context ): array {
		$items = [];

		foreach ( $this->getConfiguredItems() as $id => $item ) {
			$url = $this->getUrl( $item );
			if ( $url === null ) {
				continue;
			}

			$items[] = [
				'id' => $id,
				'label' => Labels::resolve( $context, $item, 'label', $id ),
				'description' => Labels::optional( $context, $item, 'description' ),
				'icon' => $item['icon'] ?? null,
				'url' => $url,
			];
		}

		return [ 'items' => $items ];
	}

	private function getUrl( array $item ): ?string {
		$page = $item['page'] ?? null;
		if ( is_string( $page ) && $page !== '' ) {
			$title = $this->titleFactory->newFromText( $page );
			return $title?->getLocalURL();
		}

		$url = $item['url'] ?? null;

		return is_string( $url ) && $url !== '' ? $url : null;
	}

	/**
	 * @return array Item ID => definition
	 */
	private function getConfiguredItems(): array {
		$items = [];

		foreach ( (array)$this->getConfigValue( 'items', [] ) as $id => $item ) {
			if ( is_array( $item ) && ( isset( $item['page'] ) || isset( $item['url'] ) ) ) {
				$items[(string)$id] = $item;
			}
		}

		return $items;
	}
}
