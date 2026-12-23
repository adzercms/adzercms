<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class DatabaseTest extends TestCase
{
    private const RUN = <<<'PHP'
        require $argv[1];
        echo "taking\n";
        AdzerCMS\Core\Tests\Database::hold(Doctrine\DBAL\DriverManager::getConnection(AdzerCMS\Core\Tests\Database::parameters($argv[2])));
        echo "held\n";
        sleep(60);
        PHP;
    private const WAIT_MICROSECONDS = 500000;

    private string $url;

    protected function setUp(): void
    {
        $this->url = Database::ofLane((string) $_SERVER['DATABASE_URL'], 99);
    }

    protected function tearDown(): void
    {
        Database::drop(Database::parameters($this->url));
    }

    #[Group('ACMS-TEST-0023')]
    public function testRunOfAnotherTreeWaitsForDatabaseOfRunningOne(): void
    {
        $first = $this->taking();
        $first->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'held'));
        $second = $this->taking();
        $second->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'taking'));
        usleep(self::WAIT_MICROSECONDS);

        self::assertSame("taking\n", $second->getOutput(), 'the second run went past the lock of the first one');
        $first->stop();
        self::assertTrue($second->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'held')), $second->getErrorOutput());
        $second->stop();
    }

    private function taking(): Process
    {
        $run = new Process([\PHP_BINARY, '-r', self::RUN, ModuleSuite::root().'/vendor/autoload.php', $this->url]);
        $run->start();

        return $run;
    }
}
