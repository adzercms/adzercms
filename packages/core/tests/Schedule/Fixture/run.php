<?php

declare(strict_types=1);

use AdzerCMS\Core\Command\ScheduleCommand;
use AdzerCMS\Core\CoreBundle;
use AdzerCMS\Core\Tests\ModuleSuite;
use App\Kernel;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Output\StreamOutput;
use Symfony\Component\DependencyInjection\ContainerInterface;

[, $root, $log, $outcomes, $schedule] = $argv ?? throw new LogicException('the run takes the arguments of a console');

require $root.'/config/hold.php';
require $root.'/vendor/autoload.php';

ModuleSuite::environment('test');
$kernel = new Kernel('test', true);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
if (!$container instanceof ContainerInterface) {
    throw new LogicException('the test container is missing');
}
$connection = $container->get(Connection::class);
$locks = $container->getParameter(CoreBundle::LOCK_DIRECTORY);
if (!$connection instanceof Connection || !is_string($locks)) {
    throw new LogicException('the database and the locks of the tests are missing');
}
$connection->executeQuery('select 1');

$code = (new ScheduleCommand(
    json_decode($schedule, true, flags: \JSON_THROW_ON_ERROR),
    $kernel,
    $connection,
    $locks,
    $outcomes,
))(new StreamOutput(fopen($log, 'w') ?: throw new RuntimeException('the output of the run is not opened')));
$connection->executeQuery('select 1');

exit($code);
