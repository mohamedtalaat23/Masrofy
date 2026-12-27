<?php

$suite = $argv[1] ?? '';
if (!in_array($suite, ['money', 'html', 'planning', 'migrations', 'sync'], true)) {
    fwrite(STDERR, "Choose a test suite: money, html, planning, migrations or sync.\n");
    exit(2);
}

// Catch failures before Laravel's console exception handler can render them
// and allow a standalone PHP process to exit successfully.
try {
    require __DIR__."/$suite.php";
} catch (Throwable $error) {
    fwrite(STDERR, (string)$error.PHP_EOL);
    exit(1);
}
