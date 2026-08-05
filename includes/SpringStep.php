<?php

namespace WikiOasis\Spring;

use MediaWiki\Context\IContextSource;
use StatusValue;

/**
 * Base class for the steps shipped with Spring, and a reasonable starting point for
 * a farm's own. It handles the parts of a step that come from configuration rather
 * than from code: its title, its icon, and whether it may be skipped.
 *
 * Subclasses are constructed through ObjectFactory, which passes the step's ID and
 * its 'config' array first and then anything listed under 'services':
 *
 *     public function __construct( string $id, array $config, Foo $foo ) {
 *         parent::__construct( $id, $config );
 *     }
 */
abstract class SpringStep implements ISpringStep {

	public function __construct(
		protected readonly string $id,
		protected readonly array $config
	) {
	}

	/** @inheritDoc */
	public function getId(): string {
		return $this->id;
	}

	/** @inheritDoc */
	public function getComponent(): string {
		return (string)( $this->config['component'] ?? $this->getDefaultComponent() );
	}

	/** The component a step renders with when its configuration does not name one. */
	abstract protected function getDefaultComponent(): string;

	/** @inheritDoc */
	public function isAvailable( IContextSource $context ): bool {
		return true;
	}

	/**
	 * @inheritDoc
	 * @param IContextSource $context @phan-unused-param
	 */
	public function validate( array $answer, IContextSource $context ): StatusValue {
		return StatusValue::newGood();
	}

	/**
	 * @inheritDoc
	 * @param array $answer @phan-unused-param
	 * @param ChangeSet $changes @phan-unused-param
	 * @param IContextSource $context @phan-unused-param
	 */
	public function apply( array $answer, ChangeSet $changes, IContextSource $context ): void {
	}

	/**
	 * This step's heading. Also used for the notes a step leaves on the ChangeSet, so
	 * that a note reads with the same wording the user actually saw.
	 */
	protected function getTitle( IContextSource $context ): string {
		$fallback = $context->msg( "spring-step-{$this->id}" );

		return Labels::resolve(
			$context, $this->config, 'title',
			$fallback->exists() ? $fallback->text() : $this->id
		);
	}

	/**
	 * @inheritDoc
	 *
	 * Subclasses add their choices in getStepDefinition() rather than overriding
	 * this, so that every step carries the same chrome.
	 */
	public function getDefinition( IContextSource $context ): array {
		return [
			'id' => $this->id,
			'component' => $this->getComponent(),
			'title' => $this->getTitle( $context ),
			'description' => Labels::optional( $context, $this->config, 'description' )
				?? $this->defaultDescription( $context ),
			'icon' => $this->config['icon'] ?? null,
			// Required holds the Next button until answered; optional adds a Skip.
			'required' => (bool)( $this->config['required'] ?? false ),
			'optional' => (bool)( $this->config['optional'] ?? false ),
		] + $this->getStepDefinition( $context );
	}

	/**
	 * The choices and current answer for this step.
	 *
	 * @param IContextSource $context @phan-unused-param
	 */
	protected function getStepDefinition( IContextSource $context ): array {
		return [];
	}

	/**
	 * Steps shipped with Spring describe themselves through spring-step-<id>-desc
	 * when their configuration does not.
	 */
	private function defaultDescription( IContextSource $context ): ?string {
		$message = $context->msg( "spring-step-{$this->id}-desc" );
		return $message->exists() ? $message->text() : null;
	}

	/** Reads a value out of this step's 'config' array. */
	protected function getConfigValue( string $key, mixed $default = null ): mixed {
		return $this->config[$key] ?? $default;
	}
}
