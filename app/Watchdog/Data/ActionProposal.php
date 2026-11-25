<?php

namespace App\Watchdog\Data;

use App\Enums\ActionType;
use App\Enums\Priority;
use App\Watchdog\Exceptions\InvalidAiOutput;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * The AI's validated answer for one issue: a judgement (priority, summary, reasoning)
 * and one or two actions.
 */
final readonly class ActionProposal
{
    /** Usually one action; two only when two different people need to hear from us. */
    public const MAX_ACTIONS = 2;

    /**
     * @param  list<DraftAction>  $actions  Main action first.
     */
    public function __construct(
        public Priority $priority,
        public string $summary,
        public string $reasoning,
        public array $actions,
    ) {}

    /**
     * JSON schema sent to Claude as a structured output format, so the API itself
     * constrains the response to this shape.
     *
     * @return array<string, mixed>
     */
    public static function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'priority' => [
                    'type' => 'string',
                    'enum' => array_column(Priority::cases(), 'value'),
                    'description' => 'high = legal/financial risk or health and safety, act within 1-2 days; medium = act this week; low = routine.',
                ],
                'summary' => [
                    'type' => 'string',
                    'description' => 'One sentence (under 25 words) for the property manager.',
                ],
                'reasoning' => [
                    'type' => 'string',
                    'description' => 'Why this matters and why you chose these actions, in 2-4 sentences.',
                ],
                'actions' => [
                    'type' => 'array',
                    'description' => 'Usually one action. Two only when two different people need to hear from us. Never more than two.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'action_type' => [
                                'type' => 'string',
                                'enum' => array_column(ActionType::cases(), 'value'),
                            ],
                            'draft_message' => [
                                'anyOf' => [['type' => 'string'], ['type' => 'null']],
                                'description' => 'Ready-to-send message for this action, or null for no_action.',
                            ],
                        ],
                        'required' => ['action_type', 'draft_message'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['priority', 'summary', 'reasoning', 'actions'],
            'additionalProperties' => false,
        ];
    }

    /**
     * Validates decoded AI output and builds a proposal.
     *
     * The API enforces the schema above, but we validate again: JSON schema can't express
     * every rule (lengths, at most two actions, "message required unless no_action"), and a
     * refused or cut-off response may not match it at all.
     *
     * @param  array<mixed>  $data
     *
     * @throws InvalidAiOutput
     */
    public static function fromArray(array $data): self
    {
        $validator = Validator::make($data, [
            'priority' => ['required', Rule::enum(Priority::class)],
            'summary' => ['required', 'string', 'max:300'],
            'reasoning' => ['required', 'string', 'max:3000'],
            'actions' => ['required', 'array', 'min:1', 'max:'.self::MAX_ACTIONS],
            'actions.*' => ['array'],
            'actions.*.action_type' => ['required', Rule::enum(ActionType::class), 'distinct'],
            'actions.*.draft_message' => ['nullable', 'string', 'max:3000', 'required_unless:actions.*.action_type,no_action'],
        ]);

        $validator->after(function (ValidatorInstance $validator) use ($data) {
            $types = is_array($data['actions'] ?? null) ? array_column($data['actions'], 'action_type') : [];

            if (count($types) > 1 && in_array(ActionType::NoAction->value, $types, true)) {
                $validator->errors()->add('actions', 'no_action cannot be combined with other actions.');
            }
        });

        if ($validator->fails()) {
            throw new InvalidAiOutput('Output failed validation: '.implode(' ', $validator->errors()->all()));
        }

        return new self(
            priority: Priority::from($data['priority']),
            summary: $data['summary'],
            reasoning: $data['reasoning'],
            actions: array_values(array_map(
                fn (array $action) => new DraftAction(ActionType::from($action['action_type']), $action['draft_message'] ?? null),
                $data['actions'],
            )),
        );
    }

    /**
     * @return array{priority: string, summary: string, reasoning: string, actions: list<array{action_type: string, draft_message: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'priority' => $this->priority->value,
            'summary' => $this->summary,
            'reasoning' => $this->reasoning,
            'actions' => array_map(fn (DraftAction $action) => $action->toArray(), $this->actions),
        ];
    }
}
