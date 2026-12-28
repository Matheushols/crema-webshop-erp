<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Ai;

interface AiProvider
{
    public function name(): string;

    /** Whether each call costs real money. */
    public function isBilled(): bool;

    /** The model it will use, so the price is known before the call. */
    public function model(): string;

    /** @throws AiFailed */
    public function answer(AiRequest $request): AiAnswer;
}
