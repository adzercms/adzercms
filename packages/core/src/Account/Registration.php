<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Account;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Site\Zones;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

use function Symfony\Component\Translation\t;

final readonly class Registration implements Owner
{
    public const NAME = 'account.registration';

    /** @param iterable<AccountPolicy> $policies */
    public function __construct(
        private Settings $settings,
        private UserRepository $users,
        private Consents $consents,
        #[AutowireIterator(AccountPolicy::class)]
        private iterable $policies,
        private EntityManagerInterface $em,
        private AdvertisingConsent $advertising,
        private Zones $zones,
    ) {
    }

    public function settingFields(): array
    {
        return $this->granted() ? [] : [new Field(self::NAME, t('core.setting.registration'), Type::Toggle, page: Page::General)];
    }

    public function offered(): bool
    {
        return $this->settings->on(self::NAME) || $this->granted();
    }

    public function open(?string $phone = null, ?string $email = null): User
    {
        $user = (new User())->setStatus(Status::Active)->setZone($this->zones->current());

        if (null !== $phone && null === $this->users->findOneBy(['phone' => $phone])) {
            $user->setPhone($phone);
        }
        if (null !== $email && null === $this->users->findOneBy(['email' => $email])) {
            $user->setEmail($email);
        }

        $this->em->persist($user);
        $this->em->flush();
        $this->consents->registered($user);
        $this->advertising->registered($user);

        foreach ($this->policies as $policy) {
            $policy->registered($user);
        }

        return $user;
    }

    private function granted(): bool
    {
        foreach ($this->policies as $policy) {
            if ($policy->registration()) {
                return true;
            }
        }

        return false;
    }
}
