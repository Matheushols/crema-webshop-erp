<?php

declare(strict_types=1);

namespace Crema\Catalog\Http;

/** How the shop window dresses a coffee: colour, roast and recipe. Prices and descriptions belong to the product. */
final readonly class Presentation
{
    /**
     * @param  list<string>  $notes
     * @param  array<string, string>  $recipe
     */
    private function __construct(
        public string $theme,
        public string $brew,
        public string $roast,
        public int $roastLevel,
        public array $notes,
        public string $method,
        public string $tip,
        public array $recipe,
    ) {}

    public static function of(string $sku): self
    {
        return match (true) {
            str_starts_with($sku, 'ESP') => new self(
                'berry', 'espresso', 'Medium-dark', 4, ['Dark chocolate', 'Hazelnut'], 'Pull a short, slow shot',
                'Grind fine. If the shot runs fast and tastes sour, go finer. If it drips and tastes bitter, go coarser.',
                ['Coffee' => '18 g', 'In the cup' => '36 g', 'Time' => '25–30 s'],
            ),
            default => new self(
                'sun', 'filter', 'Light', 2, ['Bergamot', 'Apricot'], 'Pour it slowly, in circles',
                'Grind medium. Wet the coffee first, wait half a minute until it stops bubbling, then pour the rest.',
                ['Coffee' => '30 g', 'Water' => '500 ml, 94 °C', 'Time' => '3–4 min'],
            ),
        };
    }
}
