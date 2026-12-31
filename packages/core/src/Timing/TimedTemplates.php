<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Timing;

use Twig\Environment;
use Twig\Loader\LoaderInterface;

final class TimedTemplates extends Environment
{
    public const SHARE = 'render';

    /** @param array<string, mixed> $options */
    public function __construct(LoaderInterface $loader, array $options, private readonly Timings $timings)
    {
        parent::__construct($loader, $options);
    }

    /** @param array<string, mixed> $context */
    public function render($name, array $context = []): string
    {
        return $this->timings->measure(self::SHARE, fn (): string => parent::render($name, $context));
    }
}
