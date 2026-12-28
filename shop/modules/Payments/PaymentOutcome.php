<?php

declare(strict_types=1);

namespace Crema\Payments;

enum PaymentOutcome: string
{
    case Recorded = 'recorded';
    case AlreadyProcessed = 'already_processed';
    case NeedsAttention = 'needs_attention';
}
