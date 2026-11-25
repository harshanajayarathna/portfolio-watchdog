<?php

use App\Enums\ActionType;
use App\Enums\Priority;
use App\Enums\SignalType;
use App\Watchdog\ApprovalPolicy;

it('always requires approval for high priority', function () {
    expect((new ApprovalPolicy)->requiresApproval(SignalType::RepeatMaintenance, Priority::High, ActionType::CreateTask))->toBeTrue();
});

it('requires approval for late rent and compliance even when the AI rates them low', function (SignalType $type) {
    expect((new ApprovalPolicy)->requiresApproval($type, Priority::Low, ActionType::NoAction))->toBeTrue();
})->with([SignalType::LateRent, SignalType::ComplianceDue]);

it('requires approval for anything that contacts a tenant or owner', function (ActionType $actionType) {
    expect((new ApprovalPolicy)->requiresApproval(SignalType::InspectionDue, Priority::Low, $actionType))->toBeTrue();
})->with([ActionType::EmailOwner, ActionType::TextTenant, ActionType::BookInspection]);

it('lets low-risk internal actions skip approval', function (ActionType $actionType) {
    expect((new ApprovalPolicy)->requiresApproval(SignalType::RepeatMaintenance, Priority::Medium, $actionType))->toBeFalse();
})->with([ActionType::CreateTask, ActionType::NoAction]);
