<?php

namespace App\Watchdog\Data;

use App\Enums\ActionType;
use App\Enums\Priority;
use App\Watchdog\Exceptions\InvalidAiOutput;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The AI's proposed response to a signal, after validation.
 */
final readonly class ActionProposal
{
    public function __construct(
        public Priority $priority,
        public string $summary,
        public string $reasoning,
        public ActionType $actionType,
        public ?string $draftMessage,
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
                    'description' => 'Why this matters and why you chose this action, in 2-4 sentences.',
                ],
                'action_type' => [
                    'type' => 'string',
                    'enum' => array_column(ActionType::cases(), 'value'),
                ],
                'draft_message' => [
                    'anyOf' => [['type' => 'string'], ['type' => 'null']],
                    'description' => 'Ready-to-send message for the chosen action, or null for no_action.',
                ],
            ],
            'required' => ['priority', 'summary', 'reasoning', 'action_type', 'draft_message'],
            'additionalProperties' => false,
        ];
    }

    /**
     * Validates decoded AI output and builds a proposal.
     *
     * The API enforces the schema above, but we validate again: JSON schema can't express
     * every rule (lengths, "message required unless no_action"), and a refused or cut-off
     * response may not match it at all.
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
            'action_type' => ['required', Rule::enum(ActionType::class)],
            'draft_message' => ['nullable', 'string', 'max:3000', 'required_unless:action_type,no_action'],
        ]);

        if ($validator->fails()) {
            throw new InvalidAiOutput('Output failed validation: '.implode(' ', $validator->errors()->all()));
        }

        return new self(
            priority: Priority::from($data['priority']),
            summary: $data['summary'],
            reasoning: $data['reasoning'],
            actionType: ActionType::from($data['action_type']),
            draftMessage: $data['draft_message'] ?? null,
        );
    }

    /**
     * @return array{priority: string, summary: string, reasoning: string, action_type: string, draft_message: string|null}
     */
    public function toArray(): array
    {
        return [
            'priority' => $this->priority->value,
            'summary' => $this->summary,
            'reasoning' => $this->reasoning,
            'action_type' => $this->actionType->value,
            'draft_message' => $this->draftMessage,
        ];
    }
}
