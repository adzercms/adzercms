<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Order;

use AdzerCMS\Opotopo\SettingsPage;
use AdzerCMS\Support\DigestLine;
use AdzerCMS\Support\DigestSection;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

// ACMS-OTO-0018
final readonly class EventDigest implements DigestSection
{
    public function __construct(
        private Connection $connection,
        private TranslatorInterface $translator,
        private SettingsPage $page,
    ) {
    }

    public function lines(): array
    {
        $failure = $this->connection->failure();

        return null === $failure ? [] : [new DigestLine($failure->trans($this->translator), $this->page->url())];
    }

    public function summary(int $count): TranslatableInterface
    {
        return t('opotopo.events.summary');
    }
}
