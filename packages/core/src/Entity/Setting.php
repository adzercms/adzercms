<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Entity;

use AdzerCMS\Contracts\Journal\Journaled;
use AdzerCMS\Contracts\Journal\Recorded;
use AdzerCMS\Core\Site\Hosts;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[Journaled('core.journal.setting', value: 'value')]
class Setting implements Recorded
{
    public const TABLE = 'setting';
    private const NAME = 64;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: self::NAME + 1 + Hosts::ZONE)]
        public readonly string $name,
        #[ORM\Column(type: Types::TEXT)]
        private string $value,
    ) {
    }

    public function journalName(): string
    {
        return $this->name;
    }

    public function setValue(string $value): void
    {
        $this->value = $value;
    }
}
