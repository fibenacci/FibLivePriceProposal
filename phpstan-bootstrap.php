<?php declare(strict_types=1);

$autoloadCandidates = [
    __DIR__ . '/vendor/autoload.php',
    __DIR__ . '/../../../vendor/autoload.php',
];

/** @var array<string, bool> $loaded */
$loaded = [];
foreach ($autoloadCandidates as $autoloadFile) {
    if (isset($loaded[$autoloadFile]) || !is_file($autoloadFile)) {
        continue;
    }

    require_once $autoloadFile;
    $loaded[$autoloadFile] = true;
}

if ($loaded !== []) {
    return;
}

fwrite(STDERR, "FibPriceProposal phpstan-bootstrap: no vendor/autoload.php found.\n");
