<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Notice;

final class BotFailed extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $again = false, public readonly bool $silent = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
