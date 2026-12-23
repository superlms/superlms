<?php

namespace App\Services\Gemini;

/**
 * A change Ask AI cannot propose or make, with the reason to give for it
 * ({@see LmsChanges}).
 */
class ChangeRefused extends \RuntimeException {}
