<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui\Fixture;

use AdzerCMS\Contracts\Ui\Fragment;

final class Spot implements Fragment
{
    public const TEMPLATE = '@Theme/_actions.html.twig';

    public string $place = self::HEAD;

    public function place(): string
    {
        return $this->place;
    }

    public function fragment(?int $subject): array
    {
        return ['template' => self::TEMPLATE, 'context' => ['actions' => []]];
    }
}
