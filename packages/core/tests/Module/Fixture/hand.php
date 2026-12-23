<?php

declare(strict_types=1);

use AdzerCMS\Core\Kernel;
use AdzerCMS\Core\Module\Composition;
use AdzerCMS\Core\Module\Relay;
use AdzerCMS\Core\Tests\ModuleSuite;

[, $project, $root, $step] = $argv ?? throw new LogicException('the handover takes the arguments of a console');

require $project.'/vendor/autoload.php';

ModuleSuite::environment('test');
$queue = fopen($root.'/var/lock/queue', 'c') ?: throw new RuntimeException('the queue is not opened');
flock($queue, \LOCK_EX);
echo getmypid(), "\n";

$relay = new Relay(new class($root) extends Kernel {
    public function __construct(private readonly string $root)
    {
        parent::__construct('test', true);
    }

    public function getProjectDir(): string
    {
        return $this->root;
    }
});
match ($step) {
    'compose' => $relay->hand(new Composition($queue, $root, 'tree', $root.'/var/stage.log', ['sh', '-c', 'echo composed; exit 3'], ['COMPOSER_AUTH' => 'granted']), 7),
    'done' => $relay->report(7, null),
    'refused' => $relay->report(7, 'composer refused'),
    default => throw new LogicException($step),
};
