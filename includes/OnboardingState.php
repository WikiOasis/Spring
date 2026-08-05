<?php

namespace WikiOasis\Spring;

use stdClass;

/**
 * Where a wiki has got to with onboarding. One row of spring_onboarding, or a
 * pending state for a wiki that has no row yet.
 *
 * Progress is per wiki rather than per user: the wizard configures the wiki, so once
 * it is finished — or dismissed — it is finished for everyone who could have run it.
 */
class OnboardingState {

	public const PENDING = 'pending';

	public const IN_PROGRESS = 'in-progress';

	public const DISMISSED = 'dismissed';

	public const COMPLETED = 'completed';

	public function __construct(
		private readonly string $state,
		private readonly ?string $flow = null,
		private readonly ?string $step = null,
		private readonly array $answers = [],
		private readonly ?string $actor = null,
		private readonly ?string $touched = null,
		private readonly ?string $completed = null
	) {
	}

	public static function newPending(): self {
		return new self( self::PENDING );
	}

	public static function newFromRow( ?stdClass $row ): self {
		if ( !$row ) {
			return self::newPending();
		}

		$answers = json_decode( (string)( $row->so_answers ?? '' ), true );

		return new self(
			(string)$row->so_state,
			$row->so_flow !== null ? (string)$row->so_flow : null,
			$row->so_step !== null ? (string)$row->so_step : null,
			is_array( $answers ) ? $answers : [],
			$row->so_actor !== null ? (string)$row->so_actor : null,
			$row->so_touched !== null ? (string)$row->so_touched : null,
			$row->so_completed !== null ? (string)$row->so_completed : null
		);
	}

	/** Rebuilds the state from the array form the cache holds. */
	public static function newFromArray( array $data ): self {
		return new self(
			(string)( $data['state'] ?? self::PENDING ),
			$data['flow'] ?? null,
			$data['step'] ?? null,
			(array)( $data['answers'] ?? [] ),
			$data['actor'] ?? null,
			$data['touched'] ?? null,
			$data['completed'] ?? null
		);
	}

	public function getState(): string {
		return $this->state;
	}

	public function getFlow(): ?string {
		return $this->flow;
	}

	public function getStep(): ?string {
		return $this->step;
	}

	public function getAnswers(): array {
		return $this->answers;
	}

	public function getActor(): ?string {
		return $this->actor;
	}

	public function getTouched(): ?string {
		return $this->touched;
	}

	public function getCompleted(): ?string {
		return $this->completed;
	}

	public function isCompleted(): bool {
		return $this->state === self::COMPLETED;
	}

	public function isDismissed(): bool {
		return $this->state === self::DISMISSED;
	}

	/**
	 * Whether the wizard still has something to offer. A dismissed wiki counts as
	 * settled: it can still be opened from Special:Spring, it just stops opening on
	 * its own.
	 */
	public function needsOnboarding(): bool {
		return !$this->isCompleted() && !$this->isDismissed();
	}

	/** The form the cache and the client both use. */
	public function toArray(): array {
		return [
			'state' => $this->state,
			'flow' => $this->flow,
			'step' => $this->step,
			'answers' => $this->answers,
			'actor' => $this->actor,
			'touched' => $this->touched,
			'completed' => $this->completed,
		];
	}
}
