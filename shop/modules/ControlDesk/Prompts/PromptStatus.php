<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

enum PromptStatus: string
{
    case Draft = 'DRAFT';
    case Evaluating = 'EVALUATING';
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';
    case Active = 'ACTIVE';
    case Retired = 'RETIRED';

    /** BR08: only a version that passed its evaluation, now or in the past, can be activated. */
    public function canBeActivated(): bool
    {
        return $this === self::Approved || $this === self::Retired;
    }
}
