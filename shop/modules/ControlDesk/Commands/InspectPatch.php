<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Commands;

use Crema\ControlDesk\Prompts\PatchInspector;
use Illuminate\Console\Command;

final class InspectPatch extends Command
{
    protected $signature = 'gate:inspect-patch';

    protected $description = 'Read a patch from standard input and fail when it changes the gate itself';

    public function handle(): int
    {
        $files = PatchInspector::needsReview((string) stream_get_contents(STDIN));

        if ($files === []) {
            $this->info('The patch does not change the gate.');

            return self::SUCCESS;
        }
        $this->error('Needs a human review, because it changes the gate, its tests or its configuration:');
        foreach ($files as $file) {
            $this->line("  {$file}");
        }

        return self::FAILURE;
    }
}
