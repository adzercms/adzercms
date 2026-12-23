<?php

declare(strict_types=1);

use AdzerCMS\Core\Tests\Database;
use AdzerCMS\Core\Tests\ModuleSuite;
use AdzerCMS\Core\Tests\Suites;
use Symfony\Component\Process\Process;

$root = (string) getcwd();
require $root.'/vendor/autoload.php';

$options = array_filter(getopt('', ['changed:', 'filter:'], $rest) ?: [], is_string(...));
$suites = new Suites($root);
$chosen = array_values(array_filter(array_slice($_SERVER['argv'], $rest), is_string(...)));
if (isset($options['changed'])) {
    $affected = new Process([\PHP_BINARY, __DIR__.'/adzercms-affected', $options['changed']], $root);
    $chosen = preg_split('~\s+~', $affected->mustRun()->getOutput(), flags: \PREG_SPLIT_NO_EMPTY) ?: [];
    if ([] === $chosen) {
        fwrite(\STDOUT, "no suite is touched\n");
        exit(0);
    }
}
$unknown = array_diff($chosen, $suites->names());
if ([] !== $unknown) {
    fwrite(\STDERR, sprintf("no suite %s in phpunit.dist.xml\nusage: adzercms-suites [--changed <base commit>] [--filter <pattern>] [<suite>...]\n", implode(', ', $unknown)));
    exit(2);
}

exit($suites->pass($chosen ?: $suites->names(), Database::listed(ModuleSuite::database($root)), $options['filter'] ?? null) ? 0 : 1);
