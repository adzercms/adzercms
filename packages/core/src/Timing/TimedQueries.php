<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Timing;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

final readonly class TimedQueries implements Middleware
{
    public const SHARE = 'db';

    public function __construct(
        private Timings $timings,
    ) {
    }

    public function wrap(Driver $driver): Driver
    {
        return new class($driver, $this->timings) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly Timings $timings)
            {
                parent::__construct($driver);
            }

            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                return new TimedConnection($this->timings->measure(TimedQueries::SHARE, fn (): Connection => parent::connect($params)), $this->timings);
            }
        };
    }
}
