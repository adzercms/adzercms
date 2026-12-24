<?php

declare(strict_types=1);

namespace AdzerCMS\Payments;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Payments\Entity\Closing;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\Repository\ClosingRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @phpstan-import-type Item from Payment */
final readonly class Closings
{
    public function __construct(
        private EntityManagerInterface $em,
        private ClosingRepository $closings,
        private PaymentService $payments,
        private TranslatorInterface $translator,
    ) {
    }

    /** @param list<Item> $items */
    public function record(Payment $payment, string $series, string $number, array $items, ?string $phone, ?string $email): ?Refusal
    {
        $closing = new Closing($payment, $series, $number, $items, PaymentService::sum($items), ContactKind::Phone->normalize($phone), ContactKind::Email->normalize($email));
        $refusal = $this->payments->unclosable($closing);
        if (null !== $refusal) {
            return $refusal;
        }

        $this->em->wrapInTransaction(function () use ($closing): void {
            $this->em->lock($closing->getPayment(), LockMode::PESSIMISTIC_WRITE);
            if (null === $this->closings->findOneBy(['payment' => $closing->getPayment(), 'series' => $closing->getSeries(), 'number' => $closing->getNumber()])) {
                $this->em->persist($closing);
            }
        });

        return null;
    }

    /** @param list<int> $besides */
    public function reopen(string $series, string $number, bool $returned, array $besides = []): void
    {
        $this->em->wrapInTransaction(function () use ($series, $number, $returned, $besides): void {
            foreach ($this->closings->numbered($series, $number) as $closing) {
                if (!$closing->isSent()) {
                    $this->em->remove($closing);
                } elseif ($returned && !\in_array($closing->getPayment()->getId(), $besides, true)) {
                    $closing->return();
                }
            }
        });
    }

    public function returned(string $series, string $number): bool
    {
        return array_any($this->closings->findBy(['series' => $series, 'number' => $number]), static fn (Closing $closing): bool => $closing->isReturned());
    }

    /** @return array{sent: list<string>, failures: list<string>} */
    public function round(): array
    {
        $sent = [];
        $failures = [];
        foreach ($this->closings->unsent() as $closing) {
            $outcome = $this->em->wrapInTransaction(function () use ($closing): Refusal|bool {
                $held = $this->closings->reread($closing);
                if (null === $held || $held->isSent()) {
                    return false;
                }
                $refusal = $this->payments->close($held);
                if (null === $refusal) {
                    $held->send();
                }

                return $refusal ?? true;
            });

            if ($outcome instanceof Refusal) {
                $failures[] = \sprintf('%s — %s', $closing->key(), $outcome->reason->trans($this->translator));
            } elseif ($outcome) {
                $sent[] = \sprintf('%s %s', $closing->key(), $closing->getAmount());
            }
        }

        return ['sent' => $sent, 'failures' => $failures];
    }
}
