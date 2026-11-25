<?php

namespace App\Watchdog\Exceptions;

use RuntimeException;

/**
 * Claude answered, but the answer can't be used (not JSON, fails validation, refused, cut off).
 * Handled per signal: retry once, then mark the signal "needs human review".
 */
class InvalidAiOutput extends RuntimeException {}
