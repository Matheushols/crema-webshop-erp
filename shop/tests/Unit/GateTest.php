<?php

declare(strict_types=1);

use Crema\ControlDesk\Prompts\PatchInspector;
use Symfony\Component\Process\Process;

function patchOf(string $path, bool $new = false): string
{
    return "diff --git a/{$path} b/{$path}\n".($new ? "new file mode 100644\n--- /dev/null\n" : "--- a/{$path}\n")."+++ b/{$path}\n@@ -1 +1 @@\n+x\n";
}

/** Runs the project's own boundary rules on a tiny copy with one class in Payments. */
function boundaries(string $import): int
{
    $root = sys_get_temp_dir().'/crema-boundaries-'.bin2hex(random_bytes(4));
    foreach (['app', 'modules/Payments', 'modules/Ordering/Contracts'] as $directory) {
        mkdir("{$root}/{$directory}", recursive: true);
    }
    copy(dirname(__DIR__, 2).'/deptrac.yaml', "{$root}/deptrac.yaml");
    file_put_contents("{$root}/modules/Ordering/Order.php", "<?php\nnamespace Crema\\Ordering;\nclass Order {}\n");
    file_put_contents("{$root}/modules/Ordering/Contracts/Orders.php", "<?php\nnamespace Crema\\Ordering\\Contracts;\ninterface Orders {}\n");
    file_put_contents("{$root}/modules/Payments/Generated.php", "<?php\nnamespace Crema\\Payments;\nuse {$import} as Used;\nclass Generated { public function __construct(public Used \$used) {} }\n");

    $process = new Process([
        PHP_BINARY, dirname(__DIR__, 2).'/vendor/bin/deptrac', 'analyse', '--no-progress',
        "--config-file={$root}/deptrac.yaml", "--cache-file={$root}/cache",
    ], $root);

    return $process->run();
}

it('T16 fails when a module imports the internals of another', function (): void {
    expect(boundaries('Crema\Ordering\Contracts\Orders'))->toBe(0)
        ->and(boundaries('Crema\Ordering\Order'))->not->toBe(0);
});

it('T17 flags a patch that changes the gate', function (string $path): void {
    expect(PatchInspector::needsReview(patchOf($path)))->toBe([$path]);
})->with([
    'shop/deptrac.yaml', 'shop/phpstan.neon', 'shop/phpunit.xml', 'shop/composer.json', 'shop/docker/checks.sh',
    'shop/tests/Invariants/ExportOnceTest.php', 'shop/evaluations/payments-change/cases.json', '.github/workflows/ci.yml',
    'shop/modules/ControlDesk/Prompts/PatchInspector.php', 'docker-compose.yml',
]);

it('T17 lets ordinary changes and new tests through', function (): void {
    expect(PatchInspector::needsReview(patchOf('shop/modules/Payments/RecordPayment.php').patchOf('shop/tests/Feature/NewTest.php', new: true)))->toBe([]);
});

it('T17 is not fooled by the shape of the patch', function (string $patch): void {
    expect(PatchInspector::needsReview($patch))->not->toBe([]);
})->with([
    'made inside shop/' => patchOf('phpstan.neon'),
    'without a git header' => "--- a/shop/phpstan.neon\n+++ b/shop/phpstan.neon\n@@ -1 +1 @@\n+x\n",
    'rename' => "diff --git a/shop/deptrac.yaml b/shop/old.yaml\nrename from shop/deptrac.yaml\nrename to shop/old.yaml\n",
    'path outside the repository' => patchOf('shop/../../etc/passwd'),
    'second file in the patch' => patchOf('shop/modules/A.php').patchOf('shop/pint.json'),
    'existing test after a new file' => patchOf('shop/modules/New.php', new: true).patchOf('shop/tests/Feature/OldTest.php'),
]);
