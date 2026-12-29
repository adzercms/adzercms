<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use AdzerCMS\Contracts\Ui\Titled;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

// ACMS-CORE-1375
final readonly class Act implements \Stringable, Titled
{
    private const MOMENT = 'Y-m-d\TH:i:s.uP';

    public \DateTimeImmutable $at;

    public function __construct(public string $kind, public string $subject = '', ?\DateTimeImmutable $at = null)
    {
        $this->at = $at ?? now();
    }

    public static function from(string $value): self
    {
        [$at, $kind, $subject] = explode(' ', $value, 3) + ['', '', ''];

        return new self($kind, $subject, new \DateTimeImmutable($at));
    }

    public function __toString(): string
    {
        return rtrim($this->at->format(self::MOMENT).' '.$this->kind.' '.$this->subject);
    }

    public function label(): TranslatableInterface
    {
        return t($this->kind, ['subject' => t($this->subject)]);
    }
}
