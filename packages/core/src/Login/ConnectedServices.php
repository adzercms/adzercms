<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Login;

use AdzerCMS\Contracts\Login\LoginService;
use AdzerCMS\Contracts\Login\MiniApp;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Core\Account\Avatars;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Account\Registration;
use AdzerCMS\Core\Entity\ConnectedService;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Security\RecordDeleted;
use AdzerCMS\Core\Security\UserChecker;
use AdzerCMS\Core\Ui\Entries;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\Exception\AccountStatusException;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final class ConnectedServices
{
    public function __construct(
        private readonly ConnectedServiceRepository $connected,
        private readonly UserRepository $users,
        private readonly Switches $switches,
        private readonly UserChecker $checker,
        private readonly EntityManagerInterface $em,
        private readonly EventDispatcherInterface $events,
        private readonly Entries $entries,
        private readonly Registration $registration,
        private readonly Avatars $avatars,
    ) {
    }

    public function enter(string $service, Profile $profile): User|Refusal
    {
        $known = $this->connected->profile($service, $profile->id);
        $user = $known?->getUser();
        $verified = self::contacts($profile, true);
        foreach ($verified as [, $contact]) {
            $user ??= $this->users->byLogin($contact);
        }

        if (null === $user) {
            if (!$this->registration->offered() || $this->held(self::contacts($profile, false))) {
                return new Refusal(t('core.login.unknown', ['service' => $this->name($service)]));
            }
            $opened = [];
            foreach ($verified as [$kind, $contact]) {
                $opened[$kind->value] = $contact;
            }
            $user = $this->registration->open($opened[ContactKind::Phone->value] ?? null, $opened[ContactKind::Email->value] ?? null);
        }
        try {
            $this->checker->checkPostAuth($user);
        } catch (RecordDeleted $deleted) {
            return $this->entries->refusal(t($deleted->getMessageKey(), $deleted->getMessageData(), 'security'), CabinetEntry::Forgot);
        } catch (AccountStatusException $refused) {
            return new Refusal(t($refused->getMessageKey(), $refused->getMessageData(), 'security'));
        }

        return $this->connect($known, $user, $service, $profile) ?? $user;
    }

    public function link(User $user, string $service, Profile $profile): ?Refusal
    {
        $known = $this->connected->profile($service, $profile->id);
        if (null !== $known && $known->getUser() !== $user) {
            return new Refusal(t('core.login.taken', ['service' => $this->name($service)]));
        }

        return $this->connect($known, $user, $service, $profile);
    }

    public function unlink(User $user, string $service): ?Refusal
    {
        $connected = $this->connected->of($user);
        $link = $connected[$service] ?? null;
        if (null === $link) {
            return new Refusal(t('core.login.absent'));
        }

        $ways = array_intersect_key($this->ways(), $connected);
        if (null === $user->getPassword() && isset($ways[$service]) && 1 === \count($ways)) {
            return $this->entries->refusal(t('core.login.last_way'), CabinetEntry::Security);
        }

        $this->em->remove($link);
        $this->em->flush();

        return null;
    }

    public function name(string $service): TranslatableInterface
    {
        return $this->ways()[$service] ?? throw new \LogicException(\sprintf('neither a login service nor a mini app of %s is enabled', $service));
    }

    /** @return array<string, TranslatableInterface> */
    public function apps(): array
    {
        $apps = [];
        foreach ($this->switches->enabled(MiniApp::class) as [$app]) {
            $apps[$app->service()] = $app->name();
        }

        return $apps;
    }

    /** @return array<string, TranslatableInterface> */
    private function ways(): array
    {
        return array_map(static fn (array $module): TranslatableInterface => $module[0]->name(), $this->switches->enabled(LoginService::class)) + $this->apps();
    }

    private function connect(?ConnectedService $known, User $user, string $service, Profile $profile): ?Refusal
    {
        if (null === $known) {
            if (isset($this->connected->of($user)[$service])) {
                return new Refusal(t('core.login.other', ['service' => $this->name($service)]));
            }
            $this->em->persist(new ConnectedService($user, $service, $profile->id, $profile->label()));
        } else {
            $known->name($profile->label());
        }

        if (!$user->isNamed()) {
            $user->setName($profile->lastName, $profile->firstName, null);
        }
        $this->avatars->fill($user, $profile->picture);
        foreach (self::contacts($profile, true) as [$kind, $contact]) {
            if (null === $user->getContact($kind) && null === $this->users->byLogin($contact)) {
                $user->setContact($kind, $contact);
            }
        }
        $this->em->flush();
        if (null === $known) {
            $this->events->dispatch(new ServiceConnected($user, $service, $profile));
        }

        return null;
    }

    /** @param list<array{ContactKind, string}> $contacts */
    private function held(array $contacts): bool
    {
        foreach ($contacts as [, $contact]) {
            if (null !== $this->users->byLogin($contact)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{ContactKind, string}> */
    private static function contacts(Profile $profile, bool $verified): array
    {
        $contacts = [];
        foreach ([[ContactKind::Phone, $profile->phone, $profile->phoneVerified], [ContactKind::Email, $profile->email, $profile->emailVerified]] as [$kind, $value, $proven]) {
            $contact = $kind->normalize($value);
            if (null !== $contact && $proven === $verified) {
                $contacts[] = [$kind, $contact];
            }
        }

        return $contacts;
    }
}
