<?php

namespace App\Enums;

enum SignalStatus: string
{
    // Detected by a rule check, not yet seen by the AI.
    case New = 'new';
    // The AI produced a valid proposed action.
    case Reasoned = 'reasoned';
    // The AI failed (bad output, timeout) so a human must look at the raw facts.
    case NeedsReview = 'needs_review';
}
