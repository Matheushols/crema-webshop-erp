<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

enum PromptKind: string
{
    /** Its output is a patch, judged by the quality gate. */
    case Build = 'build';

    /** Its output is text for the shop, judged by automatic checks. */
    case Runtime = 'runtime';
}
