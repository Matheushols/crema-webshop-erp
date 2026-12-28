<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

/** Automatic checks on runtime text: length, required facts, nothing invented. */
final class OutputChecks
{
    /** Claims that sell coffee and must come from the facts, never from the model. */
    private const array CLAIMS = [
        'organic', 'fair trade', 'fairtrade', 'rainforest', 'certified', 'award', 'single origin', 'carbon neutral',
        'brazil', 'ethiopia', 'colombia', 'kenya', 'guatemala', 'sumatra', 'peru', 'honduras', 'yirgacheffe', 'sidamo',
    ];

    private const int DEFAULT_MAX_CHARACTERS = 600;

    /**
     * @param  array{max_characters?: int, required?: list<string>, forbidden?: list<string>}  $checks
     * @return string|null what is wrong, or null
     */
    public static function problem(string $output, string $facts, array $checks): ?string
    {
        $text = mb_strtolower(trim($output));
        $facts = mb_strtolower($facts);

        if ($text === '') {
            return 'The answer is empty.';
        }
        if (mb_strlen($text) > ($limit = $checks['max_characters'] ?? self::DEFAULT_MAX_CHARACTERS)) {
            return 'Longer than '.$limit.' characters.';
        }
        if (preg_match('/<[a-z\/!]|https?:|\{\{/', $text) === 1) {
            return 'Contains markup or a link.';
        }
        foreach ($checks['required'] ?? [] as $fact) {
            if (! str_contains($text, mb_strtolower($fact))) {
                return "Does not mention: {$fact}";
            }
        }
        foreach ($checks['forbidden'] ?? [] as $phrase) {
            if (str_contains($text, mb_strtolower($phrase))) {
                return "Contains: {$phrase}";
            }
        }
        foreach (self::CLAIMS as $claim) {
            if (str_contains($text, $claim) && ! str_contains($facts, $claim)) {
                return "Claims something the facts do not say: {$claim}";
            }
        }

        return null;
    }
}
