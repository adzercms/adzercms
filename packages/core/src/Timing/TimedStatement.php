<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Timing;

use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class TimedStatement extends AbstractStatementMiddleware
{
    public function __construct(Statement $statement, private readonly Timings $timings)
    {
        parent::__construct($statement);
    }

    public function execute(): Result
    {
        return $this->timings->measure(TimedQueries::SHARE, fn (): Result => parent::execute());
    }
}
