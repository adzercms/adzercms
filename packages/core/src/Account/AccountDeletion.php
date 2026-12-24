<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Account;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Core\Confirmation\ConfirmationService;
use AdzerCMS\Core\Entity\Confirmation;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Ui\Entries;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

use function Symfony\Component\Translation\t;

final readonly class AccountDeletion
{
    /** @param iterable<AccountPolicy> $policies */
    public function __construct(
        #[AutowireIterator(AccountPolicy::class)]
        private iterable $policies,
        private Settings $settings,
        private ConfirmationService $confirmations,
        private Notifier $notifier,
        private Entries $entries,
        private EntityManagerInterface $em,
    ) {
    }

    public function offered(): bool
    {
        foreach ($this->policies as $policy) {
            if ($policy->deletion()) {
                return true;
            }
        }

        return $this->settings->on(Registration::NAME);
    }

    public function blocked(User $user): ?Refusal
    {
        if (Role::Admin === $user->getRole()) {
            return new Refusal(t('core.deletion.operator'));
        }

        if (null === $user->getEmail() || !$this->notifier->reachable(ContactKind::Email)) {
            return $this->entries->refusal(t('core.deletion.no_mail'), CabinetEntry::Contacts);
        }

        return null;
    }

    public function refusal(User $user): ?Refusal
    {
        $blocked = $this->blocked($user);
        if (null !== $blocked) {
            return $blocked;
        }

        foreach ($this->policies as $policy) {
            $refusal = $policy->deletionRefusal($user);
            if (null !== $refusal) {
                return $refusal;
            }
        }

        return null;
    }

    public function request(User $user): ?Refusal
    {
        return $this->refusal($user) ?? match ($this->confirmations->requestDeletion($user)) {
            ContactOutcome::Sent => null,
            ContactOutcome::TooOften => new Refusal(t('core.confirmation.too_often')),
            default => new Refusal(t('core.deletion.unsent')),
        };
    }

    public function confirm(Confirmation $confirmation): ?Refusal
    {
        $user = $confirmation->requireUser();
        $refusal = $this->refusal($user);

        if (null !== $refusal) {
            return $refusal;
        }

        $confirmation->use();
        $user->delete();
        $this->em->flush();

        return null;
    }
}
