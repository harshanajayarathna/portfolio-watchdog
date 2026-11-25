<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\DemoResetController;
use App\Http\Controllers\EvalController;
use App\Http\Controllers\IssueReviewController;
use App\Http\Controllers\IssuesController;
use App\Http\Controllers\ProposedActionController;
use App\Http\Controllers\ScanController;
use Illuminate\Support\Facades\Route;

// The app is the dashboard; guests are sent to the login page by the auth middleware.
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [IssuesController::class, 'index'])->name('dashboard');
    Route::post('scan', [ScanController::class, 'store'])->name('scan.store');

    Route::post('actions/{action}/approve', [ProposedActionController::class, 'approve'])->name('actions.approve');
    Route::post('actions/{action}/dismiss', [ProposedActionController::class, 'dismiss'])->name('actions.dismiss');
    Route::post('issues/{signal}/reviewed', [IssueReviewController::class, 'store'])->name('issues.reviewed');

    Route::get('activity', [ActivityLogController::class, 'index'])->name('activity.index');

    Route::get('evals', [EvalController::class, 'index'])->name('evals.index');
    Route::post('evals', [EvalController::class, 'store'])->name('evals.store');

    Route::post('demo/reset', [DemoResetController::class, 'store'])->name('demo.reset');
});

require __DIR__.'/settings.php';
