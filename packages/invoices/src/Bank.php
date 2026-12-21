<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Ui\ContentSource;
use AdzerCMS\Core\Setting\Settings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class Bank implements ContentSource
{
    private const FAULT = 'invoices.bank.fault';
    private const FAULT_AT = 'invoices.bank.fault_at';

    private ?BankService $module;

    /** @param iterable<BankService> $modules */
    public function __construct(
        #[AutowireIterator(BankService::class)] iterable $modules,
        private Settings $settings,
        private TranslatorInterface $translator,
        private EntityManagerInterface $em,
    ) {
        $this->module = [...$modules][0] ?? null;
    }

    public function module(): ?BankService
    {
        return $this->module;
    }

    public function link(): ?BankLink
    {
        if (null === $this->module) {
            return null;
        }

        $fault = $this->settings->get(self::FAULT);

        return new BankLink(
            $this->module->ready(),
            $this->module instanceof ConsentBank ? $this->module->consented() : null,
            $this->module->facts(),
            '' === $fault ? null : $fault,
            $this->settings->moment(self::FAULT_AT),
        );
    }

    public function failed(BankFailed $failure): void
    {
        $this->settings->save(self::field(self::FAULT), $failure->reason->trans($this->translator));
        $this->settings->stamp(self::field(self::FAULT_AT), now());
        $this->em->flush();
    }

    public function recovered(): void
    {
        if ('' === $this->settings->get(self::FAULT)) {
            return;
        }

        $this->settings->clear(self::field(self::FAULT));
        $this->settings->clear(self::field(self::FAULT_AT));
        $this->em->flush();
    }

    public function sources(Request $request): array
    {
        return [self::FORM => $this->module instanceof ConsentBank ? $this->module->origins() : []];
    }

    private static function field(string $name): Field
    {
        return new Field($name, t('invoices.bank.fault'));
    }
}
