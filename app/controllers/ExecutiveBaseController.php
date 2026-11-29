<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use RuntimeException;

/** Shared error handling for the Executive Office controllers. */
abstract class ExecutiveBaseController extends Controller
{
    /** Translate a domain failure into a safe, non-technical message. */
    protected function fail(RuntimeException $e, string $back): void
    {
        $key = match ($e->getMessage()) {
            'forbidden' => 'forbidden',
            'validation' => 'validation',
            'duplicate' => 'duplicate',
            'not_found' => 'not_found',
            'invalid_transition' => 'invalid_transition',
            'reason_required' => 'reason_required',
            'minutes_approved' => 'minutes_approved',
            'attendees_required' => 'attendees_required',
            'cycle' => 'cycle',
            'identity_required' => 'identity_required',
            'already_dispatched' => 'already_dispatched',
            'already_acknowledged' => 'already_acknowledged',
            'dispatch_required' => 'dispatch_required',
            'invalid_date', 'future_date', 'date_before_letter', 'date_before_dispatch' => 'invalid_date',
            'no_file', 'upload_error', 'invalid_type', 'too_large', 'write_failed' => $e->getMessage(),
            default => 'generic',
        };
        Flash::error(__('executive.error.' . $key));
        $this->redirect($back);
    }

    protected function forbidUnless(bool $allowed): void
    {
        if (!$allowed) {
            ErrorHandler::renderForbidden();
            exit;
        }
    }
}
