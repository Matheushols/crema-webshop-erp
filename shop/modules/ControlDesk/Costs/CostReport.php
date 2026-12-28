<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Costs;

use Crema\ControlDesk\Prompts\AiRunResult;
use Illuminate\Database\ConnectionInterface;
use stdClass;

/** BR10: the cost that matters is the cost per accepted result. */
final readonly class CostReport
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return list<array{prompt: string, version: int, model: string, runs: int, accepted: int, input_tokens: int,
     *     output_tokens: int, cost: numeric-string, per_run: numeric-string, per_accepted: numeric-string|null,
     *     results: array<string, array{runs: int, cost: numeric-string}>}>
     */
    public function lines(?string $promptKey = null): array
    {
        $rows = $this->db->table('ai_runs')
            ->when($promptKey !== null, static fn ($query) => $query->where('prompt_key', $promptKey))
            ->groupBy('prompt_key', 'version', 'model', 'result')
            ->orderBy('prompt_key')->orderBy('version')->orderBy('model')->orderBy('result')
            ->selectRaw('prompt_key, version, model, result, COUNT(*) AS runs, SUM(cost) AS cost,
                SUM(input_tokens) AS input_tokens, SUM(output_tokens) AS output_tokens')
            ->get();
        $lines = [];

        foreach ($rows as $row) {
            [$prompt, $version, $model, $result] = [self::text($row, 'prompt_key'), self::whole($row, 'version'), self::text($row, 'model'), self::text($row, 'result')];
            $line = $lines["{$prompt}|{$version}|{$model}"] ?? [
                'prompt' => $prompt, 'version' => $version, 'model' => $model, 'runs' => 0, 'accepted' => 0,
                'input_tokens' => 0, 'output_tokens' => 0, 'cost' => '0', 'results' => [],
            ];
            $runs = self::whole($row, 'runs');
            $cost = number_format((float) self::text($row, 'cost'), 6, '.', '');

            $line['runs'] += $runs;
            $line['accepted'] += $result === AiRunResult::Accepted->value ? $runs : 0;
            $line['input_tokens'] += self::whole($row, 'input_tokens');
            $line['output_tokens'] += self::whole($row, 'output_tokens');
            $line['cost'] = bcadd($line['cost'], $cost, 6);
            $line['results'][$result] = ['runs' => $runs, 'cost' => $cost];
            $lines["{$prompt}|{$version}|{$model}"] = $line;
        }

        return array_values(array_map(static fn (array $line): array => [
            ...$line,
            'per_run' => bcround(bcdiv($line['cost'], (string) max(1, $line['runs']), 8), 4),
            'per_accepted' => self::perAccepted($line['cost'], $line['accepted']),
        ], $lines));
    }

    /**
     * @param  numeric-string  $cost
     * @return numeric-string|null null when nothing was accepted: the money bought nothing
     */
    public static function perAccepted(string $cost, int $accepted): ?string
    {
        return $accepted === 0 ? null : bcround(bcdiv($cost, (string) $accepted, 8), 4);
    }

    private static function text(stdClass $row, string $column): string
    {
        return is_scalar($row->{$column}) ? (string) $row->{$column} : '';
    }

    private static function whole(stdClass $row, string $column): int
    {
        return (int) self::text($row, $column);
    }
}
