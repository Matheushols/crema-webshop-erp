<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

/** Finds changes to the gate itself. Code must not pass by weakening its own checks. */
final class PatchInspector
{
    private const array GATE_FILES = [
        '#^(shop|erp-simulator)/(deptrac\.yaml|phpstan[^/]*\.neon|pint\.json|phpunit\.xml|composer\.(json|lock)|Dockerfile|\.dockerignore|Caddyfile)$#',
        '#^(shop|erp-simulator)/docker/#',
        '#^shop/modules/ControlDesk/Prompts/#',
        '#^shop/evaluations/#',
        '#^(\.github|scripts)/#',
        '#^(docker-compose[^/]*\.yml|\.gitattributes)$#',
    ];

    /** @return list<string> files that need a human review, whatever the gate says */
    public static function needsReview(string $patch): array
    {
        $flagged = [];
        foreach (self::files($patch) as $path => $isNew) {
            $isTest = preg_match('#^(shop|erp-simulator)/tests/#', $path) === 1;

            // New tests are welcome. Changing an existing one is how a check gets weaker.
            if (str_contains($path, '..') || ($isTest && ! $isNew)
                || array_any(self::GATE_FILES, static fn (string $pattern): bool => preg_match($pattern, $path) === 1)) {
                $flagged[] = $path;
            }
        }

        return $flagged;
    }

    /** @return array<string, bool> path from the repository root => whether the file is new */
    public static function files(string $patch): array
    {
        $files = [];
        $isNew = false;

        foreach (preg_split('/\R/', $patch) ?: [] as $line) {
            if (preg_match('#^diff --git "?a/(.+?)"? "?b/(.+?)"?$#', $line, $match) === 1) {
                $isNew = false;
                $files += [self::normalise($match[1]) => false, self::normalise($match[2]) => false];
            } elseif (str_starts_with($line, 'new file mode') || $line === '--- /dev/null') {
                $isNew = true;
            } elseif (preg_match('#^(?:---|\+\+\+) "?[ab]/(.+?)"?(?:\t.*)?$#', $line, $match) === 1
                || preg_match('#^(?:rename|copy) (?:from|to) "?(.+?)"?$#', $line, $match) === 1) {
                $files[self::normalise($match[1])] = $isNew;
                $isNew = $isNew && str_starts_with($line, '---');
            }
        }

        return $files;
    }

    /** Accepts patches made from the repository root or from inside shop/. */
    private static function normalise(string $path): string
    {
        return preg_match('#^(shop|erp-simulator|scripts|docs|\.github)/|^(docker-compose[^/]*\.yml|README\.md|\.git[^/]*|\.env[^/]*)$#', $path) === 1
            ? $path
            : "shop/{$path}";
    }
}
