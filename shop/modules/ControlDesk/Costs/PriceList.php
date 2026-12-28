<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Costs;

use Crema\ControlDesk\Ai\AiAnswer;
use Crema\ControlDesk\Ai\AiProvider;
use Crema\ControlDesk\Prompts\PromptRuleBroken;

/** Dollars per million tokens, from the configuration. */
final readonly class PriceList
{
    /** @param array<string, array{input: string, output: string}> $prices */
    public function __construct(private array $prices) {}

    /** @return array{input: numeric-string, output: numeric-string} */
    public function for(AiProvider $provider): array
    {
        $price = $this->prices[$provider->model()] ?? null;

        if ($price !== null && is_numeric($price['input']) && is_numeric($price['output'])) {
            return ['input' => $price['input'], 'output' => $price['output']];
        }
        if (! $provider->isBilled()) {
            return ['input' => '0', 'output' => '0'];
        }

        // Without a price the budget could not stop anything.
        throw new PromptRuleBroken("No price for {$provider->model()}. Set AI_PRICE_INPUT and AI_PRICE_OUTPUT.");
    }

    /**
     * @param  array{input: numeric-string, output: numeric-string}  $price
     * @return numeric-string
     */
    public static function cost(array $price, AiAnswer $answer): string
    {
        return bcdiv(bcadd(
            bcmul((string) $answer->inputTokens, $price['input'], 6),
            bcmul((string) $answer->outputTokens, $price['output'], 6), 6,
        ), '1000000', 6);
    }
}
