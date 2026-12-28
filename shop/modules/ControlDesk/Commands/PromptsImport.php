<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Commands;

use Crema\ControlDesk\Prompts\PromptLibrary;
use Crema\ControlDesk\Prompts\PromptRuleBroken;
use Illuminate\Console\Command;

final class PromptsImport extends Command
{
    protected $signature = 'prompts:import';

    protected $description = 'Import new prompt versions from the repository into the registry';

    public function handle(PromptLibrary $library): int
    {
        try {
            $changes = $library->import();
        } catch (PromptRuleBroken $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
        $this->info($changes === [] ? 'Nothing new.' : 'Imported '.implode(', ', $changes).'.');

        return self::SUCCESS;
    }
}
