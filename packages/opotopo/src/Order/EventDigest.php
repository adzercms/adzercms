<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Order;

use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Opotopo\OpotopoBundle;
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
        private Entries $entries,
    ) {
    }

    public function lines(): array
    {
        $failure = $this->connection->failure();

        return null === $failure ? [] : [new DigestLine(
            $failure->trans($this->translator),
            $this->entries->url(AdminEntry::ModuleSettings, ['key' => Registry::lowerKey(OpotopoBundle::class)], true),
        )];
    }

    public function summary(int $count): TranslatableInterface
    {
        return t('opotopo.events.summary');
    }
}
