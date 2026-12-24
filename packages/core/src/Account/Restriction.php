<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Account;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\Badged;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class Restriction implements Badged
{
    public function __construct(public ?\DateTimeImmutable $until)
    {
    }

    public function label(): TranslatableInterface
    {
        return null === $this->until ? t('core.restriction.endless') : t('core.restriction.until', ['until' => $this->until]);
    }

    public function badge(): string
    {
        return 'warning';
    }

    public function refusal(): Refusal
    {
        return new Refusal(null === $this->until ? t('core.restriction.refusal.endless') : t('core.restriction.refusal.until', ['until' => $this->until]));
    }
}
