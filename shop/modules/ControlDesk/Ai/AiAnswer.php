<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Ai;

final readonly class AiAnswer
{
    /** @param bool|null $gatePassed the recorded gate result, when the answer is a recorded patch */
    public function __construct(
        public string $text,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
        public int $durationMs,
        public ?bool $gatePassed = null,
        public ?string $gateDetail = null,
    ) {}
}
