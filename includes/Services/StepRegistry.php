<?php

namespace WikiOasis\Spring\Services;

use MediaWiki\Config\ServiceOptions;
use MediaWiki\Logger\LoggerFactory;
use Throwable;
use Wikimedia\ObjectFactory\ObjectFactory;
use WikiOasis\Spring\ConfigNames;
use WikiOasis\Spring\ISpringStep;

class StepRegistry {

	public const CONSTRUCTOR_OPTIONS = [
		ConfigNames::Flows,
		ConfigNames::IntroSteps,
		ConfigNames::OutroSteps,
		ConfigNames::Steps,
	];

	private const OBJECT_FACTORY_KEYS = [
		'args',
		'class',
		'factory',
		'optional_services',
		'services',
	];

	/** @var array<string,?ISpringStep> */
	private array $instances = [];

	public function __construct(
		private readonly ObjectFactory $objectFactory,
		private readonly ServiceOptions $options
	) {
		$options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
	}

	public function getStep( string $id ): ?ISpringStep {
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[$id];
		}

		$this->instances[$id] = $this->createStep( $id );
		return $this->instances[$id];
	}

	private function createStep( string $id ): ?ISpringStep {
		$entry = $this->options->get( ConfigNames::Steps )[$id] ?? null;
		if ( !is_array( $entry ) ) {
			return null;
		}

		$spec = array_intersect_key(
			$entry,
			array_fill_keys( self::OBJECT_FACTORY_KEYS, true )
		);

		if ( !isset( $spec['class'] ) && !isset( $spec['factory'] ) ) {
			LoggerFactory::getInstance( 'Spring' )->warning(
"step '$id' names neither a class nor a factory." );
			return null;
		}

		try {
			$step = $this->objectFactory->createObject( $spec, [
				'extraArgs' => [ $id, (array)( $entry['config'] ?? [] ) ],
				'assertClass' => ISpringStep::class,
			] );
		} catch ( Throwable $e ) {
			LoggerFactory::getInstance( 'Spring' )->warning(
"could not build step '$id': " . $e->getMessage() );
			return null;
		}

		return $step;
	}

	/**
	 * @return array Flow ID => definition, as configured
	 */
	public function getFlows(): array {
		return array_filter(
			(array)$this->options->get( ConfigNames::Flows ),
			static fn ( $flow ): bool => is_array( $flow )
		);
	}

	public function hasFlow( string $flow ): bool {
		return array_key_exists( $flow, $this->getFlows() );
	}

	/** @return string[] */
	public function getIntroStepIds(): array {
		return $this->filterRegistered( (array)$this->options->get( ConfigNames::IntroSteps ) );
	}

	/** @return string[] */
	public function getOutroStepIds(): array {
		return $this->filterRegistered( (array)$this->options->get( ConfigNames::OutroSteps ) );
	}

	/** @return string[] */
	public function getFlowStepIds( string $flow ): array {
		$flows = $this->getFlows();
		return $this->filterRegistered( (array)( $flows[$flow]['steps'] ?? [] ) );
	}

	/**
	 * @param ?string $flow Null before a route has been chosen, which leaves just
	 *   the intro steps.
	 * @return string[]
	 */
	public function getStepIds( ?string $flow ): array {
		$ids = array_merge(
			$this->getIntroStepIds(),
			$flow !== null && $this->hasFlow( $flow ) ? $this->getFlowStepIds( $flow ) : [],
			$this->getOutroStepIds()
		);

		// A step listed twice is shown once, where it was first mentioned.
		return array_values( array_unique( $ids ) );
	}

	/**
	 * @param array $ids
	 * @return string[]
	 */
	private function filterRegistered( array $ids ): array {
		$registered = (array)$this->options->get( ConfigNames::Steps );

		return array_values( array_filter(
			$ids,
			static fn ( $id ): bool => is_string( $id ) && isset( $registered[$id] )
		) );
	}
}
