<?php

declare(strict_types=1);

namespace App\Auth;

/** One role per person. Writing a prompt and approving it are different jobs. */
enum Role: string
{
    case Catalogue = 'catalogue';
    case Operations = 'operations';
    case PromptAuthor = 'prompt_author';
    case PromptApprover = 'prompt_approver';

    public function label(): string
    {
        return match ($this) {
            self::Catalogue => 'Catalogue',
            self::Operations => 'Operations',
            self::PromptAuthor => 'Prompt author',
            self::PromptApprover => 'Prompt approver',
        };
    }
}
