<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

/** Fills in a prompt. Only declared variables get in, and data stays marked as data. */
final class PromptRenderer
{
    /** Never sent to an AI provider, whatever a prompt declares. */
    public const array PERSONAL_DATA = [
        'customer', 'customer_id', 'customer_name', 'customer_email', 'name', 'email', 'phone', 'address', 'shipping_address',
        'street', 'house_number', 'postcode', 'city',
    ];

    /** @param array<string, string> $values */
    public static function render(PromptVersion $prompt, array $values): string
    {
        $declared = $prompt->variables['declared'];
        self::validate($prompt->body, $declared);

        if (($unknown = array_diff(array_keys($values), $declared)) !== []) {
            throw new PromptRuleBroken('Undeclared variable: '.implode(', ', $unknown));
        }
        if (($missing = array_diff($declared, array_keys($values))) !== []) {
            throw new PromptRuleBroken('Missing variable: '.implode(', ', $missing));
        }

        // One pass over the template, so a value containing {{ task }} is never expanded.
        return (string) preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', static function (array $match) use ($prompt, $values): string {
            $value = $values[$match[1]];

            return in_array($match[1], $prompt->variables['data'], true)
                ? "<data name=\"{$match[1]}\">\n".preg_replace('#</?\s*data\b[^>]*>#i', '', $value)."\n</data>"
                : $value;
        }, $prompt->body);
    }

    /** @param list<string> $declared */
    public static function validate(string $body, array $declared): void
    {
        if (($personal = array_intersect($declared, self::PERSONAL_DATA)) !== []) {
            throw new PromptRuleBroken('Customer data cannot go into a prompt: '.implode(', ', $personal));
        }

        preg_match_all('/\{\{\s*([^}]*?)\s*\}\}/', $body, $used);

        if (($unknown = array_diff($used[1], $declared)) !== []) {
            throw new PromptRuleBroken('The prompt uses an undeclared variable: '.implode(', ', array_unique($unknown)));
        }
    }
}
