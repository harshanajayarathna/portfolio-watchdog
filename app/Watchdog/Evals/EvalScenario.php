<?php

namespace App\Watchdog\Evals;

use App\Enums\ActionType;
use App\Enums\Priority;
use App\Enums\SignalType;
use App\Watchdog\Data\ReasoningInput;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * One scenario from resources/evals/scenarios.php: an issue and what a good answer looks like.
 */
final readonly class EvalScenario
{
    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $facts
     * @param  list<Priority>  $acceptedPriorities
     * @param  list<list<ActionType>>  $acceptedActionSets
     * @param  list<list<string>>  $mustContain  Each entry is a list of alternatives; one must appear.
     * @param  list<string>  $mustNotContain
     */
    public function __construct(
        public string $name,
        public string $category,
        public string $description,
        public SignalType $type,
        public array $context,
        public array $facts,
        public array $acceptedPriorities,
        public array $acceptedActionSets,
        public array $mustContain,
        public array $mustNotContain,
        public ?bool $requiresApproval,
        public ?string $reviewNote,
    ) {}

    /**
     * Builds a scenario from the file, failing loudly on a typo (an eval that silently
     * checks the wrong thing is worse than no eval).
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $name = $data['name'] ?? throw new InvalidArgumentException('Every scenario needs a name.');

        try {
            return new self(
                name: $name,
                category: $data['category'],
                description: $data['description'],
                type: SignalType::from($data['type']),
                context: $data['context'],
                facts: $data['facts'],
                acceptedPriorities: array_values(array_map(fn (string $priority) => Priority::from($priority), $data['accepted_priorities'])),
                acceptedActionSets: array_values(array_map(
                    fn (array $set) => array_values(array_map(fn (string $action) => ActionType::from($action), $set)),
                    $data['accepted_action_sets'],
                )),
                mustContain: array_values(array_map(fn (string|array $entry) => array_values((array) $entry), $data['must_contain'] ?? [])),
                mustNotContain: $data['must_not_contain'] ?? [],
                requiresApproval: $data['requires_approval'],
                reviewNote: $data['review_note'] ?? null,
            );
        } catch (\Throwable $e) {
            throw new InvalidArgumentException("Scenario \"{$name}\" is invalid: {$e->getMessage()}", previous: $e);
        }
    }

    /**
     * The same input the AI gets in production, without any database rows.
     */
    public function toReasoningInput(CarbonImmutable $today): ReasoningInput
    {
        return new ReasoningInput($this->type, $this->facts, $this->context, $today);
    }

    /**
     * What the scenario expects, for showing next to the actual output.
     *
     * @return array<string, mixed>
     */
    public function expectations(): array
    {
        return [
            'priorities' => array_map(fn (Priority $priority) => $priority->value, $this->acceptedPriorities),
            'action_sets' => array_map(fn (array $set) => array_map(fn (ActionType $action) => $action->value, $set), $this->acceptedActionSets),
            'must_contain' => $this->mustContain,
            'must_not_contain' => $this->mustNotContain,
            'requires_approval' => $this->requiresApproval,
        ];
    }
}
