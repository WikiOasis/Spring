<?php

namespace WikiOasis\Spring\Steps;

use MediaWiki\Context\IContextSource;
use StatusValue;
use WikiOasis\Spring\ChangeSet;
use WikiOasis\Spring\Labels;
use WikiOasis\Spring\Services\ImportSources;
use WikiOasis\Spring\SpringStep;

class ImportStep extends SpringStep {

	public function __construct(
		string $id,
		array $config,
		private readonly ImportSources $sources
	) {
		parent::__construct( $id, $config );
	}

	protected function getDefaultComponent(): string {
		return 'spring-import-step';
	}

	public function isAvailable( IContextSource $context ): bool {
		if ( !$this->sources->getAll() ) {
			return false;
		}

		$right = (string)$this->getConfigValue( 'required-right', '' );

		return $right === '' || $context->getAuthority()->isAllowed( $right );
	}

	protected function getStepDefinition( IContextSource $context ): array {
		$items = [];

		foreach ( $this->sources->getAll() as $key => $source ) {
			$items[] = [
				'key' => (string)$key,
				'label' => Labels::resolve( $context, $source, 'label', (string)$key ),
				'description' => Labels::optional( $context, $source, 'description' ),
			];
		}

		return [
			'items' => $items,
			'multiple' => (bool)$this->getConfigValue( 'multiple', true ),
			'answer' => [
				'items' => $this->sources->filterKeys(
					(array)$this->getConfigValue( 'defaults', [] )
				),
			],
		];
	}

	public function validate( array $answer, IContextSource $context ): StatusValue {
		$status = StatusValue::newGood();
		$submitted = (array)( $answer['items'] ?? [] );

		foreach ( $submitted as $key ) {
			if ( !is_string( $key ) || !$this->sources->has( $key ) ) {
				$status->fatal( 'spring-error-badimport', is_string( $key ) ? $key : '?' );
			}
		}

		if ( !$this->getConfigValue( 'multiple', true ) && count( $submitted ) > 1 ) {
			$status->fatal( 'spring-error-single', $this->getId() );
		}

		return $status;
	}

	public function apply( array $answer, ChangeSet $changes, IContextSource $context ): void {
		$selected = $this->sources->filterKeys( (array)( $answer['items'] ?? [] ) );
		if ( !$selected ) {
			return;
		}

		foreach ( $selected as $key ) {
			$changes->addImport( $key );
		}

		$changes->addNote( $this->getId(), 'spring-note-import', [
			$context->getLanguage()->commaList( array_map(
				fn ( string $key ): string => $this->sources->getLabel( $context, $key ),
				$selected
			) ),
			count( $selected ),
		] );
	}
}
