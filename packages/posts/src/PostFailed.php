<?php

declare(strict_types=1);

namespace AdzerCMS\Posts;

final class PostFailed extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $again = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
