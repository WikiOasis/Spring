<?php

namespace WikiOasis\Spring\Steps;

use MediaWiki\Config\Config;
use MediaWiki\Context\IContextSource;
use MediaWiki\MainConfigNames;
use MediaWiki\Registration\ExtensionRegistry;
use Miraheze\ManageWiki\Helpers\Factories\ModuleFactory;
use StatusValue;
use WikiOasis\Compass\CompassListing;
use WikiOasis\Compass\Services\CompassStatistics;
use WikiOasis\Compass\Services\CompassStore;
use WikiOasis\Spring\ChangeSet;
use WikiOasis\Spring\SpringStep;

class CompassStep extends SpringStep {

	private const THUMBNAIL_MAXLENGTH = 512;

	private const FIELDS = [
		'visible' => 'compass-visible',
		'description' => 'compass-description',
		'extendedDescription' => 'compass-extended-description',
		'thumbnail' => 'compass-thumbnail',
	];

	private const LABELS = [
		'description' => 'spring-compass-description',
		'extendedDescription' => 'spring-compass-extended',
	];

	private ?array $current = null;

	public function __construct(
		string $id,
		array $config,
		private readonly ModuleFactory $moduleFactory,
		private readonly CompassStatistics $statistics,
		private readonly CompassStore $store,
		private readonly Config $mainConfig
	) {
		parent::__construct( $id, $config );
	}

	protected function getDefaultComponent(): string {
		return 'spring-compass-step';
	}

	/**
	 * @param IContextSource $context @phan-unused-param
	 */
	public function isAvailable( IContextSource $context ): bool {
		return ExtensionRegistry::getInstance()->isLoaded( 'Compass' ) &&
			$this->moduleFactory->isEnabled( 'core' );
	}

	/**
	 * @param IContextSource $context @phan-unused-param
	 */
	protected function getStepDefinition( IContextSource $context ): array {
		return [
			'descriptions' => $this->useDescriptions(),
			'maxlength' => [
				'description' => $this->getMaxLength( 'description' ),
				'extendedDescription' => $this->getMaxLength( 'extendedDescription' ),
				'thumbnail' => self::THUMBNAIL_MAXLENGTH,
			],
			'answer' => $this->getCurrent(),
		];
	}

	public function validate( array $answer, IContextSource $context ): StatusValue {
		$status = StatusValue::newGood();

		if ( array_key_exists( 'visible', $answer ) && !is_bool( $answer['visible'] ) ) {
			$status->fatal( 'spring-error-compass-visible' );
		}

		if ( !$this->useDescriptions() ) {
			return $status;
		}

		foreach ( self::LABELS as $key => $label ) {
			if ( !array_key_exists( $key, $answer ) ) {
				continue;
			}

			if ( !is_string( $answer[$key] ) ) {
				$status->fatal( 'spring-error-compass-text', $context->msg( $label )->text() );
				continue;
			}

			$maxLength = $this->getMaxLength( $key );
			if ( mb_strlen( $answer[$key] ) > $maxLength ) {
				$status->fatal(
					'spring-error-compass-toolong',
					$context->msg( $label )->text(),
					$maxLength
				);
			}
		}

		if ( array_key_exists( 'thumbnail', $answer ) ) {
			$thumbnail = $answer['thumbnail'];

			if ( !is_string( $thumbnail ) || !CompassListing::isValidThumbnail( trim( $thumbnail ) ) ) {
				$status->fatal( 'spring-error-compass-thumbnail' );
			}
		}

		return $status;
	}

	public function apply( array $answer, ChangeSet $changes, IContextSource $context ): void {
		$current = $this->getCurrent();
		$wanted = $this->normalise( $answer, $current );

		if ( $wanted === $current ) {
			return;
		}

		$changes->setExtraField(
			self::FIELDS['visible'], $wanted['visible'], $this->getDefaultVisibility()
		);

		$description = null;
		$extendedDescription = null;
		$thumbnail = null;

		if ( $this->useDescriptions() ) {
			$description = $wanted['description'];
			$extendedDescription = $wanted['extendedDescription'];
			$thumbnail = $wanted['thumbnail'];

			$changes->setExtraField( self::FIELDS['description'], $description, '' );
			$changes->setExtraField(
				self::FIELDS['extendedDescription'], $extendedDescription, ''
			);
			$changes->setExtraField( self::FIELDS['thumbnail'], $thumbnail, '' );
		}

		$this->indexAfterCommit(
			$changes, $wanted['visible'], $description, $extendedDescription, $thumbnail
		);

		$changes->addNote( $this->getId(), $this->getNoteKey( $current, $wanted ), [
			$this->getTitle( $context ),
		] );
	}

	/**
	 * @param ChangeSet $changes
	 * @param bool $visible
	 * @param ?string $description
	 * @param ?string $extendedDescription
	 * @param ?string $thumbnail
	 */
	private function indexAfterCommit(
		ChangeSet $changes,
		bool $visible,
		?string $description,
		?string $extendedDescription,
		?string $thumbnail
	): void {
		$dbname = (string)$this->mainConfig->get( MainConfigNames::DBname );
		$statistics = $this->statistics;
		$store = $this->store;

		$changes->addPostCommit(
			static function () use (
				$store,
				$statistics,
				$dbname,
				$visible,
				$description,
				$extendedDescription,
				$thumbnail
			): void {
				$store->saveSettings(
					$dbname, $visible, $description, $extendedDescription, $thumbnail
				);

				if ( $visible ) {
					$statistics->refresh( $dbname );
				}
			}
		);
	}

	/**
	 * @param array $current
	 * @param array $wanted
	 * @return string
	 */
	private function getNoteKey( array $current, array $wanted ): string {
		if ( $wanted['visible'] === $current['visible'] ) {
			return 'spring-note-compass-updated';
		}

		return $wanted['visible']
			? 'spring-note-compass-listed'
			: 'spring-note-compass-unlisted';
	}

	/**
	 * @return array{visible:bool,description:string,extendedDescription:string,thumbnail:string}
	 */
	private function getCurrent(): array {
		if ( $this->current !== null ) {
			return $this->current;
		}

		$mwCore = $this->moduleFactory->coreLocal();

		$this->current = [
			'visible' => (bool)$mwCore->getExtraFieldData(
				self::FIELDS['visible'],
				default: $this->getDefaultVisibility()
			),
			'description' => (string)$mwCore->getExtraFieldData(
				self::FIELDS['description'],
				default: $mwCore->getExtraFieldData( 'description', default: '' )
			),
			'extendedDescription' => (string)$mwCore->getExtraFieldData(
				self::FIELDS['extendedDescription'],
				default: ''
			),
			'thumbnail' => (string)$mwCore->getExtraFieldData(
				self::FIELDS['thumbnail'],
				default: ''
			),
		];

		return $this->current;
	}

	/**
	 * @param array $answer
	 * @param array $current
	 * @return array{visible:bool,description:string,extendedDescription:string,thumbnail:string}
	 */
	private function normalise( array $answer, array $current ): array {
		$visible = array_key_exists( 'visible', $answer )
			? (bool)$answer['visible']
			: $current['visible'];

		if ( !$this->useDescriptions() ) {
			return [ 'visible' => $visible ] + $current;
		}

		$thumbnail = $this->text(
			$answer['thumbnail'] ?? $current['thumbnail'], self::THUMBNAIL_MAXLENGTH
		);

		return [
			'visible' => $visible,
			'description' => $this->text(
				$answer['description'] ?? $current['description'],
				$this->getMaxLength( 'description' )
			),
			'extendedDescription' => $this->text(
				$answer['extendedDescription'] ?? $current['extendedDescription'],
				$this->getMaxLength( 'extendedDescription' )
			),
			'thumbnail' => CompassListing::isValidThumbnail( $thumbnail ) ? $thumbnail : '',
		];
	}

	private function text( mixed $value, int $maxLength ): string {
		$text = is_scalar( $value ) ? trim( (string)$value ) : '';
		return mb_substr( $text, 0, $maxLength );
	}

	private function useDescriptions(): bool {
		return (bool)$this->mainConfig->get( 'CompassUseDescriptions' );
	}

	private function getDefaultVisibility(): bool {
		return (bool)$this->mainConfig->get( 'CompassDefaultVisibility' );
	}

	private function getMaxLength( string $key ): int {
		$name = $key === 'extendedDescription'
			? 'CompassExtendedDescriptionsMaxLength'
			: 'CompassDescriptionsMaxLength';

		return max( 1, (int)$this->mainConfig->get( $name ) );
	}
}
