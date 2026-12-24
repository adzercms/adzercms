<?php

declare(strict_types=1);

namespace AdzerCMS\Leads;

use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Leads\Entity\Lead;
use AdzerCMS\Leads\Entity\LeadEntry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class Feed
{
    public const BILL = 'bill';

    public function __construct(
        private LoginNames $logins,
        private TranslatorInterface $translator,
        private EntityManagerInterface $em,
    ) {
    }

    /** @param \Closure(): void $change */
    public function record(Lead $lead, ?User $author, \Closure $change): void
    {
        $was = $this->shown($lead);
        $change();
        $changes = [];
        foreach ($this->shown($lead) as $field => $now) {
            if ($was[$field] !== $now) {
                $changes[] = ['field' => $field, 'was' => $was[$field], 'now' => $now];
            }
        }
        if ([] !== $changes) {
            $this->em->persist(new LeadEntry($lead, $author, changes: $changes));
        }
        $this->em->flush();
    }

    /** @return array<string, ?string> */
    private function shown(Lead $lead): array
    {
        $manager = $lead->getManager();
        $due = $lead->getDue();
        $amount = $lead->getAmount();

        return [
            Handling::STAGE => $lead->getStage()->label()->trans($this->translator),
            Handling::MANAGER => null === $manager ? null : $this->logins->of($manager),
            Handling::DUE => null === $due ? null : $this->translator->trans('core.moment.day_time', ['at' => $due]),
            Handling::AMOUNT => null === $amount ? null : Money::rubles($amount)->trans($this->translator),
            self::BILL => $lead->getBill()?->label()->trans($this->translator),
            Handling::REASON => $lead->getReason(),
        ];
    }
}
