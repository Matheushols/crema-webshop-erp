<?php

declare(strict_types=1);

return [
    'default' => 'local',
    // The shop stores no files and serves none from here.
    'disks' => ['local' => ['driver' => 'local', 'root' => storage_path('app/private'), 'serve' => false]],
];
