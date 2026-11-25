<?php

use App\Enums\ActionStatus;
use App\Enums\SignalStatus;
use App\Models\Property;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->travelTo(scanDate()->setTime(9, 0));
    $this->actingAs(User::factory()->create());
});

it('sends guests to the login page', function () {
    auth()->logout();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

it('redirects the home page to the dashboard', function () {
    $this->get(route('home'))->assertRedirect('/dashboard');
});

it('lists open issues, most urgent first', function () {
    $low = assessedIssue('low');
    $high = assessedIssue('high');
    $medium = assessedIssue('medium');
    $needsReview = assessedIssue(actions: [], attributes: ['status' => SignalStatus::NeedsReview, 'priority' => null]);

    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('issues/Index')
        ->has('issues', 4)
        ->where('issues.0.id', $needsReview->id)
        ->where('issues.1.id', $high->id)
        ->where('issues.2.id', $medium->id)
        ->where('issues.3.id', $low->id)
        ->where('issues.1.priority', 'high')
        ->where('issues.1.type_label', 'Late rent')
        ->where('issues.1.tenant_name', 'Sam Taylor')
        ->where('issues.1.actions.0.type_label', 'Text tenant')
        ->where('issues.1.actions.0.recipient', 'Sam Taylor')
        ->where('issues.1.actions.0.requires_approval', true)
        ->where('issues.1.facts.days_late', 3));
});

it('signs drafts with the viewer\'s name and lists placeholders still to fill in', function () {
    $this->actingAs(User::factory()->create(['name' => 'Demo Manager']));
    assessedIssue(actions: [[
        'action_type' => 'book_inspection',
        'draft_message' => "Hi Sam, can we visit on [date/time]?\nKind regards,\n[Property Manager]",
    ]]);

    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('issues.0.actions.0.draft_message', "Hi Sam, can we visit on [date/time]?\nKind regards,\nDemo Manager")
        ->where('issues.0.actions.0.placeholders', ['[date/time]']));
});

it('keeps resolved issues in priority order too', function () {
    $decided = [['action_type' => 'text_tenant', 'status' => ActionStatus::Approved, 'decided_at' => now()]];
    $low = assessedIssue('low', $decided);
    $high = assessedIssue('high', $decided);
    $medium = assessedIssue('medium', $decided);
    $openLow = assessedIssue('low');

    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('issues.0.id', $openLow->id) // open issues always come first
        ->where('issues.1.id', $high->id)
        ->where('issues.2.id', $medium->id)
        ->where('issues.3.id', $low->id));
});

it('keeps issues resolved today (at the bottom) but hides older resolved ones', function () {
    $open = assessedIssue('low');
    $resolvedToday = assessedIssue('high', [['action_type' => 'text_tenant', 'status' => ActionStatus::Approved, 'decided_at' => now()]]);
    assessedIssue('high', [['action_type' => 'text_tenant', 'status' => ActionStatus::Approved, 'decided_at' => now()->subDays(2)]]);

    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('issues', 2)
        ->where('issues.0.id', $open->id)
        ->where('issues.1.id', $resolvedToday->id)
        ->where('issues.1.is_resolved', true));
});

it('shows the header stats', function () {
    assessedIssue('high', [
        ['action_type' => 'text_tenant'],
        ['action_type' => 'email_owner', 'status' => ActionStatus::Approved, 'decided_at' => now()],
    ]);
    assessedIssue('low', [
        ['action_type' => 'create_task', 'requires_approval' => false],
        ['action_type' => 'email_owner', 'status' => ActionStatus::Dismissed, 'decided_at' => now()],
    ]);
    Property::factory()->count(3)->create();

    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('stats', [
            'issues_today' => 2,
            'awaiting_approval' => 1, // the create_task doesn't need approval
            'approved_today' => 1,
            'dismissed_today' => 1,
        ])
        ->where('propertyCount', 5)
        ->where('demoResetEnabled', true));
});
