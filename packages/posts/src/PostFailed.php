<?php

declare(strict_types=1);

namespace AdzerCMS\Posts;

use Symfony\Contracts\Translation\TranslatableInterface;

final class PostFailed extends \RuntimeException
{
    public function __construct(public readonly TranslatableInterface $reason, public readonly bool $again = false, ?\Throwable $previous = null)
    {
        parent::__construct($previous?->getMessage() ?? '', 0, $previous);
    }
}
