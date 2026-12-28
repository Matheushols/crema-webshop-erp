<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Contracts;

interface RuntimePrompts
{
    /**
     * Runs the active version of a runtime prompt.
     *
     * @param  array<string, string>  $variables
     * @return string|null null whenever there is no text that passed its checks: use the stored text
     */
    public function text(string $promptKey, string $subject, array $variables): ?string;
}
