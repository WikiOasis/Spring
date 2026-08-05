<?php

namespace WikiOasis\Spring;

/**
 * What the wizard is going to do to the wiki, collected from every step before any
 * of it is committed. Staging here lets the answers be validated as a whole, and
 * spares ManageWiki a cache rebuild per step.
 *
 * Two steps may well touch the same thing — a template pre-fills answers that the
 * manual steps also set — so the setters are last-write-wins per item rather than
 * additive, and granting a right cancels a revoke of the same right.
 */
class ChangeSet {

	/** @var ?bool Null when no step asked about visibility */
	private ?bool $private = null;

	/** @var string[] ManageWiki extension keys */
	private array $enableExtensions = [];

	/** @var string[] ManageWiki extension keys */
	private array $disableExtensions = [];

	/** @var array Setting name => value */
	private array $settings = [];

	/** @var array Group name => [ 'grant' => [], 'revoke' => [], 'addgroups' => [], 'removegroups' => [] ] */
	private array $permissions = [];

	/** @var array Field name => [ 'value' => mixed, 'default' => mixed ] */
	private array $extraFields = [];

	/** @var array $wgSpringImportSources keys, used as a set */
	private array $imports = [];

	/** @var callable[] */
	private array $postCommit = [];

	/** @var array List of [ 'step' => id, 'key' => message key, 'params' => [] ] */
	private array $notes = [];

	public function setPrivate( bool $private ): void {
		$this->private = $private;
	}

	public function getPrivate(): ?bool {
		return $this->private;
	}

	/**
	 * @param string[] $keys ManageWiki extension keys
	 */
	public function enableExtensions( array $keys ): void {
		foreach ( $keys as $key ) {
			$this->enableExtensions[$key] = true;
			unset( $this->disableExtensions[$key] );
		}
	}

	/**
	 * @param string[] $keys ManageWiki extension keys
	 */
	public function disableExtensions( array $keys ): void {
		foreach ( $keys as $key ) {
			$this->disableExtensions[$key] = true;
			unset( $this->enableExtensions[$key] );
		}
	}

	/** @return string[] */
	public function getEnabledExtensions(): array {
		return array_keys( $this->enableExtensions );
	}

	/** @return string[] */
	public function getDisabledExtensions(): array {
		return array_keys( $this->disableExtensions );
	}

	public function setSetting( string $variable, mixed $value ): void {
		$this->settings[$variable] = $value;
	}

	public function getSettings(): array {
		return $this->settings;
	}

	/**
	 * @param string $field
	 * @param mixed $value
	 * @param mixed $default What ManageWiki reads the field as when it is unset
	 */
	public function setExtraField( string $field, mixed $value, mixed $default = null ): void {
		$this->extraFields[$field] = [
			'value' => $value,
			'default' => $default,
		];
	}

	/**
	 * @return array Field name => [ 'value' => mixed, 'default' => mixed ]
	 */
	public function getExtraFields(): array {
		return $this->extraFields;
	}

	/**
	 * @param string $group User group to give the rights to, created if it does not exist
	 * @param string[] $rights
	 */
	public function grantRights( string $group, array $rights ): void {
		foreach ( $rights as $right ) {
			$this->permissions[$group]['grant'][$right] = true;
			unset( $this->permissions[$group]['revoke'][$right] );
		}
	}

	/**
	 * @param string $group User group to take the rights from
	 * @param string[] $rights
	 */
	public function revokeRights( string $group, array $rights ): void {
		foreach ( $rights as $right ) {
			$this->permissions[$group]['revoke'][$right] = true;
			unset( $this->permissions[$group]['grant'][$right] );
		}
	}

	/**
	 * Lets other groups put users in and out of a group. Recorded against the
	 * assigning groups, which is where ManageWiki keeps it.
	 *
	 * @param string $group The group being handed out
	 * @param string[] $assigners The groups allowed to hand it out
	 */
	public function makeAssignable( string $group, array $assigners ): void {
		foreach ( $assigners as $assigner ) {
			$this->permissions[$assigner]['addgroups'][$group] = true;
			$this->permissions[$assigner]['removegroups'][$group] = true;
		}
	}

	/**
	 * @return array Group name => [ 'grant' => string[], 'revoke' => string[],
	 *   'addgroups' => string[], 'removegroups' => string[] ]
	 */
	public function getPermissions(): array {
		$permissions = [];
		foreach ( $this->permissions as $group => $data ) {
			$permissions[$group] = [
				'grant' => array_keys( $data['grant'] ?? [] ),
				'revoke' => array_keys( $data['revoke'] ?? [] ),
				'addgroups' => array_keys( $data['addgroups'] ?? [] ),
				'removegroups' => array_keys( $data['removegroups'] ?? [] ),
			];
		}

		return $permissions;
	}

	/**
	 * Queues one of the farm's prepared XML sources to be imported once everything
	 * else has been committed.
	 *
	 * Only the key is carried, never a path; it is resolved against
	 * $wgSpringImportSources when the job runs. Unlike the rest of the ChangeSet
	 * this is applied by OnboardingManager, via the job queue, rather than by
	 * ChangeApplicator.
	 */
	public function addImport( string $key ): void {
		$this->imports[$key] = true;
	}

	/** @return string[] */
	public function getImports(): array {
		return array_keys( $this->imports );
	}

	/**
	 * Anything that has to happen once ManageWiki has accepted the rest of the
	 * ChangeSet, for a step whose intent ManageWiki cannot express on its own.
	 * Callbacks run deferred, after the response, and only if the commit succeeded.
	 *
	 * @param callable $callback
	 */
	public function addPostCommit( callable $callback ): void {
		$this->postCommit[] = $callback;
	}

	/** @return callable[] */
	public function getPostCommitCallbacks(): array {
		return $this->postCommit;
	}

	/**
	 * Records something the wizard did, for the summary shown when it finishes and
	 * for the Special:Log/spring entry.
	 */
	public function addNote( string $step, string $key, array $params = [] ): void {
		$this->notes[] = [
			'step' => $step,
			'key' => $key,
			'params' => $params,
		];
	}

	public function getNotes(): array {
		return $this->notes;
	}

	public function isEmpty(): bool {
		return $this->private === null &&
			!$this->enableExtensions &&
			!$this->disableExtensions &&
			!$this->settings &&
			!$this->extraFields &&
			!$this->permissions &&
			!$this->imports &&
			!$this->postCommit;
	}
}
