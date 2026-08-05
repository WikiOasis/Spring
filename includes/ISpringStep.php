<?php

namespace WikiOasis\Spring;

use MediaWiki\Context\IContextSource;
use StatusValue;

/**
 * One step of the onboarding wizard.
 *
 * Steps are registered in $wgSpringSteps and ordered by $wgSpringIntroSteps,
 * $wgSpringFlows and $wgSpringOutroSteps, so an implementation should not assume
 * anything about what comes before or after it.
 *
 * A step never writes to the wiki itself. It stages its intent on the ChangeSet and
 * ChangeApplicator commits the lot through ManageWiki in one pass.
 */
interface ISpringStep {

	/**
	 * The ID this step was registered under in $wgSpringSteps.
	 */
	public function getId(): string;

	/**
	 * The name of the Vue component that renders this step. Built-in components
	 * are registered in resources/ext.spring.wizard/registry.js; a custom step
	 * may name its own, registered from another module with
	 * mw.spring.registerStep().
	 */
	public function getComponent(): string;

	/**
	 * Whether this step applies to this wiki and this user at all. An unavailable
	 * step is left out of the wizard entirely rather than shown as skipped.
	 */
	public function isAvailable( IContextSource $context ): bool;

	/**
	 * Everything the client needs to render the step: its title and description,
	 * the choices it offers and the answer it should start from.
	 *
	 * @return array JSON-serialisable, and localised
	 */
	public function getDefinition( IContextSource $context ): array;

	/**
	 * Whether an answer from the client is one this step can act on. Called before
	 * anything is committed.
	 *
	 * @param array $answer The answer as the client submitted it
	 */
	public function validate( array $answer, IContextSource $context ): StatusValue;

	/**
	 * Stages what this answer means for the wiki. Only called with an answer that
	 * has already passed validate().
	 */
	public function apply( array $answer, ChangeSet $changes, IContextSource $context ): void;
}
