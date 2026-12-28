<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

enum AiRunResult: string
{
    case Accepted = 'accepted';
    case Failed = 'failed';
    /** The patch touches the gate itself. A person has to look, so it does not count as accepted. */
    case NeedsReview = 'needs_review';
    /** A live patch, waiting for the gate on the host. */
    case WaitingForGate = 'waiting_for_gate';
}
