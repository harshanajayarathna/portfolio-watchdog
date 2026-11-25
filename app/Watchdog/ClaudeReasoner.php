<?php

namespace App\Watchdog;

use App\Watchdog\Data\ActionProposal;
use App\Watchdog\Data\ClaudeResponse;
use App\Watchdog\Data\ReasoningInput;
use App\Watchdog\Data\ReasoningResult;
use App\Watchdog\Data\TokenUsage;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use App\Watchdog\Exceptions\ClaudeRequestFailed;
use App\Watchdog\Exceptions\InvalidAiOutput;
use Illuminate\Support\Facades\Config;

/**
 * Asks Claude to judge one issue and propose an action.
 *
 * - Per-signal problems (timeout, bad output): try once, retry once, then report failure
 *   so the caller can mark the signal "needs human review". Never crashes the scan.
 * - ClaudeConfigurationError (bad key, unknown model) is NOT caught: it stops the scan,
 *   because every other signal would fail in exactly the same way.
 */
class ClaudeReasoner
{
    private const MAX_ATTEMPTS = 2;

    private const PROMPT_PATH = 'prompts/property_manager.md';

    private bool $logToActivity = true;

    public function __construct(
        private ClaudeClient $client,
        private ActivityLogger $logger,
    ) {}

    /**
     * A copy that doesn't write each call to the activity log. Used by evals, which record
     * their calls in the eval run instead of burying the real activity under test traffic.
     */
    public function withoutActivityLog(): self
    {
        $reasoner = clone $this;
        $reasoner->logToActivity = false;

        return $reasoner;
    }

    public function reason(ReasoningInput $input): ReasoningResult
    {
        $errors = [];
        $usage = new TokenUsage;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            try {
                return ReasoningResult::success($this->attempt($input, $attempt, $usage), $usage);
            } catch (ClaudeRequestFailed|InvalidAiOutput $e) {
                $errors[] = "Attempt {$attempt}: {$e->getMessage()}";
            }
        }

        return ReasoningResult::failure($errors, $usage);
    }

    /**
     * Short hash of the system prompt, logged with every call (and stored with every eval run)
     * so results can be traced back to the exact prompt that produced them.
     */
    public function promptVersion(): string
    {
        return substr(sha1($this->systemPrompt()), 0, 8);
    }

    private function attempt(ReasoningInput $input, int $attempt, TokenUsage $usage): ActionProposal
    {
        try {
            $response = $this->client->createMessage($this->payload($input));
        } catch (ClaudeRequestFailed|ClaudeConfigurationError $e) {
            $outcome = $e instanceof ClaudeConfigurationError ? 'configuration_error' : 'request_failed';
            $this->logCall($input, $attempt, $outcome, error: $e->getMessage());

            throw $e;
        }

        $usage->add($response);

        try {
            $proposal = $this->parse($response);
        } catch (InvalidAiOutput $e) {
            $this->logCall($input, $attempt, 'invalid_output', $response, error: $e->getMessage());

            throw $e;
        }

        $this->logCall($input, $attempt, 'ok', $response, result: $proposal->toArray());

        return $proposal;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ReasoningInput $input): array
    {
        return [
            'max_tokens' => Config::integer('services.anthropic.max_tokens'),
            'system' => $this->systemPrompt(),
            'messages' => [
                ['role' => 'user', 'content' => $this->userMessage($input)],
            ],
            'output_config' => [
                'effort' => Config::string('services.anthropic.effort'),
                // Structured output: the API constrains Claude's reply to this JSON schema.
                'format' => [
                    'type' => 'json_schema',
                    'schema' => ActionProposal::jsonSchema(),
                ],
            ],
        ];
    }

    private function userMessage(ReasoningInput $input): string
    {
        $json = fn (array $data) => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return implode("\n\n", [
            "Today's date (New Zealand): {$input->today->toDateString()}",
            "Issue type: {$input->type->value}",
            "Context:\n".$json($input->context),
            "Facts found by the rule check:\n".$json($input->facts),
            'Judge how serious this is and propose the next action.',
        ]);
    }

    /**
     * @throws InvalidAiOutput
     */
    private function parse(ClaudeResponse $response): ActionProposal
    {
        // "refusal" or "max_tokens" means the JSON may be missing or cut off.
        if ($response->stopReason() !== 'end_turn') {
            throw new InvalidAiOutput("Unexpected stop reason: {$response->stopReason()}.");
        }

        $text = $response->text() ?? throw new InvalidAiOutput('Response contained no text block.');
        $data = json_decode($text, true);

        if (! is_array($data)) {
            throw new InvalidAiOutput('Response was not valid JSON.');
        }

        return ActionProposal::fromArray($data);
    }

    private function systemPrompt(): string
    {
        return (string) file_get_contents(resource_path(self::PROMPT_PATH));
    }

    /**
     * @param  array<string, mixed>|null  $result
     */
    private function logCall(
        ReasoningInput $input,
        int $attempt,
        string $outcome,
        ?ClaudeResponse $response = null,
        ?array $result = null,
        ?string $error = null,
    ): void {
        if (! $this->logToActivity) {
            return;
        }

        $this->logger->log(
            event: 'ai_call',
            // The AI's one-line summary when it worked; otherwise what went wrong.
            description: $result['summary'] ?? "Attempt {$attempt} failed ({$outcome}): {$error}",
            context: [
                'model' => $response?->model() ?? $this->client->model(),
                'prompt_version' => $this->promptVersion(),
                'attempt' => $attempt,
                'outcome' => $outcome,
                'latency_ms' => $response?->latencyMs,
                'input_tokens' => $response?->inputTokens(),
                'output_tokens' => $response?->outputTokens(),
                'stop_reason' => $response?->stopReason(),
                'result' => $result,
                'error' => $error,
            ],
            signalId: $input->signalId,
        );
    }
}
