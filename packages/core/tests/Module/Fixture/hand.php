<?php

declare(strict_types=1);

use AdzerCMS\Core\Module\Composition;
use AdzerCMS\Core\Module\Relay;
use AdzerCMS\Core\Tests\ModuleSuite;
use App\Kernel;

[, $project, $root] = $argv ?? throw new LogicException('the handover takes the arguments of a console');

require $project.'/vendor/autoload.php';

ModuleSuite::environment('test');
$queue = fopen($root.'/var/lock/queue', 'c') ?: throw new RuntimeException('the queue is not opened');
flock($queue, \LOCK_EX);
echo getmypid(), "\n";

(new Relay(new Kernel('test', true)))->hand(new Composition($queue, $root, 'tree', $root.'/var/stage.log', ['sh', '-c', 'echo composed; exit 3'], ['COMPOSER_AUTH' => 'granted']), 7);
