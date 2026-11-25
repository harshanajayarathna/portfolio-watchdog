<?php

use App\Enums\ActionType;
use App\Enums\Priority;
use App\Enums\SignalType;
use App\Watchdog\ApprovalPolicy;
use App\Watchdog\Data\ActionProposal;

function proposalWith(Priority $priority, ActionType $actionType): ActionProposal
{
    return new ActionProposal($priority, 'Summary', 'Reasoning', $actionType, 'Message');
}

it('always requires approval for high priority', function () {
    $proposal = proposalWith(Priority::High, ActionType::CreateTask);

    expect((new ApprovalPolicy)->requiresApproval(SignalType::RepeatMaintenance, $proposal))->toBeTrue();
});

it('requires approval for late rent and compliance even when the AI rates them low', function (SignalType $type) {
    $proposal = proposalWith(Priority::Low, ActionType::NoAction);

    expect((new ApprovalPolicy)->requiresApproval($type, $proposal))->toBeTrue();
})->with([SignalType::LateRent, SignalType::ComplianceDue]);

it('requires approval for anything that contacts a tenant or owner', function (ActionType $actionType) {
    $proposal = proposalWith(Priority::Low, $actionType);

    expect((new ApprovalPolicy)->requiresApproval(SignalType::InspectionDue, $proposal))->toBeTrue();
})->with([ActionType::EmailOwner, ActionType::TextTenant, ActionType::BookInspection]);

it('lets low-risk internal actions skip approval', function (ActionType $actionType) {
    $proposal = proposalWith(Priority::Medium, $actionType);

    expect((new ApprovalPolicy)->requiresApproval(SignalType::RepeatMaintenance, $proposal))->toBeFalse();
})->with([ActionType::CreateTask, ActionType::NoAction]);
