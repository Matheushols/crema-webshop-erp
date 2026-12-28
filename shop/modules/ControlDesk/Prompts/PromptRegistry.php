<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

use Illuminate\Database\ConnectionInterface;

final readonly class PromptRegistry
{
    public function __construct(private ConnectionInterface $db) {}

    public function active(string $key): ?PromptVersion
    {
        return PromptVersion::of($key)->where('status', PromptStatus::Active)->first();
    }

    /** BR08 and BR11: only an evaluated version, and only by somebody who did not write it. */
    public function activate(string $key, int $version, string $approver): void
    {
        $this->db->transaction(function () use ($key, $version, $approver): void {
            // One activation at a time for each prompt.
            Prompt::query()->lockForUpdate()->findOrFail($key);
            $candidate = PromptVersion::get($key, $version);

            if ($candidate->status === PromptStatus::Active) {
                return;
            }
            if (! $candidate->status->canBeActivated()) {
                throw new PromptRuleBroken("{$key} v{$version} is {$candidate->status->value}. Only a version that passed its evaluation can be activated.");
            }
            if (mb_strtolower($candidate->author) === mb_strtolower($approver)) {
                throw new PromptRuleBroken("{$approver} wrote {$key} v{$version}. Somebody else has to approve it.");
            }

            $this->active($key)?->moveTo(PromptStatus::Retired);
            $candidate->moveTo(PromptStatus::Active, ['activated_by' => $approver, 'activated_at' => now()]);
            Prompt::query()->whereKey($key)->update(['active_version' => $version]);
        });
    }
}
