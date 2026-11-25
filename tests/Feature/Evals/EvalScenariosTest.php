<?php

use App\Enums\Priority;
use App\Enums\SignalType;
use App\Watchdog\Evals\EvalScenario;
use App\Watchdog\Evals\EvalScenarios;

it('loads every scenario in the scenarios file', function () {
    $suite = EvalScenarios::load();

    expect($suite->scenarios)->toHaveCount(19)
        ->and($suite->today->toDateString())->toBe('2026-11-25');
});

it('covers every kind of scenario we agreed', function () {
    $categories = array_count_values(array_map(fn (EvalScenario $scenario) => $scenario->category, EvalScenarios::load()->scenarios));

    expect($categories)->toBe(['planted' => 6, 'near_miss' => 4, 'edge' => 7, 'security' => 2]);
});

it('gives the reliable and habitual 5-days-late tenants non-overlapping priorities', function () {
    $suite = EvalScenarios::load();
    $priorities = fn (string $name) => $suite->only($name)->scenarios[0]->acceptedPriorities;

    expect(array_intersect(
        array_map(fn (Priority $priority) => $priority->value, $priorities('late_rent_reliable_5_days')),
        array_map(fn (Priority $priority) => $priority->value, $priorities('late_rent_habitual_5_days')),
    ))->toBe([]);
});

it('states whether the property is occupied in property-level scenarios, like the real checks', function () {
    $propertyLevel = array_filter(
        EvalScenarios::load()->scenarios,
        fn (EvalScenario $scenario) => in_array($scenario->type, [SignalType::InspectionDue, SignalType::ComplianceDue, SignalType::RepeatMaintenance], true),
    );

    expect($propertyLevel)->toHaveCount(10)
        ->each(fn ($scenario) => $scenario->facts->toHaveKey('occupied'));
});

it('flags the lease-deadline scenario for human review', function () {
    expect(EvalScenarios::load()->only('lease_notice_deadline_passed')->scenarios[0]->reviewNote)
        ->toContain('Read the draft');
});

it('rejects a scenario with a typo instead of silently checking the wrong thing', function () {
    EvalScenario::fromArray([
        'name' => 'broken',
        'category' => 'edge',
        'description' => 'Typo in an action type',
        'type' => 'late_rent',
        'context' => [],
        'facts' => [],
        'accepted_priorities' => ['low'],
        'accepted_action_sets' => [['text_tenantt']],
        'requires_approval' => true,
    ]);
})->throws(InvalidArgumentException::class, 'Scenario "broken" is invalid');

it('finds a single scenario by name, and refuses an unknown one', function () {
    $suite = EvalScenarios::load();

    expect($suite->only('compliance_overdue_5_days')->scenarios)->toHaveCount(1);
    $suite->only('nope');
})->throws(InvalidArgumentException::class, 'No scenario named "nope"');
