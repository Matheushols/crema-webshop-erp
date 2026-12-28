<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Ai;

final readonly class AiRequest
{
    public function __construct(
        public string $promptKey,
        public int $version,
        public string $caseName,
        public string $text,
    ) {}
}
