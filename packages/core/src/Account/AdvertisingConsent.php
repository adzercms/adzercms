<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Account;

use AdzerCMS\Contracts\Notice\Advertiser;
use AdzerCMS\Contracts\Notice\Advertising;
use AdzerCMS\Contracts\Notice\Event;
use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Core\Entity\Consent;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\ConsentRepository;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Setting\Secrets;
use AdzerCMS\Core\Ui\Entries;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

final readonly class AdvertisingConsent implements RegistrationLink
{
    public const FIELD = 'advertising';
    private const SIGNATURE = 16;

    /**
     * @param iterable<Advertiser> $advertisers
     * @param list<string>         $locales
     */
    public function __construct(
        #[AutowireIterator(Advertiser::class)]
        private iterable $advertisers,
        private Consents $consents,
        private ConsentRepository $given,
        private UserRepository $users,
        private RequestStack $requests,
        private Entries $entries,
        private Secrets $secrets,
        private TranslatorInterface $translator,
        private LocaleSwitcher $switcher,
        #[Autowire(param: 'kernel.enabled_locales')] private array $locales,
        private EntityManagerInterface $em,
    ) {
    }

    public function offered(): bool
    {
        return [] !== $this->subjects();
    }

    #[AsTwigFunction('advertising_mark', needsEnvironment: true, isSafe: ['html'])]
    public function field(Environment $twig, ?User $user = null): string
    {
        return !$this->offered() || (null !== $user && $this->given($user))
            ? ''
            : $this->mark($twig, true === $this->requests->getCurrentRequest()?->request->getBoolean(self::FIELD));
    }

    #[AsTwigFunction('advertising_choice', needsEnvironment: true, isSafe: ['html'])]
    public function choice(Environment $twig, User $user): string
    {
        return $this->offered() ? $this->mark($twig, $this->given($user)) : '';
    }

    public function parameters(): array
    {
        return true === $this->requests->getMainRequest()?->request->getBoolean(self::FIELD) ? [self::FIELD => $this->switcher->getLocale()] : [];
    }

    public function registered(User $user): void
    {
        $language = $this->requests->getMainRequest()?->query->getString(self::FIELD);
        if (\in_array($language, $this->locales, true)) {
            $this->switcher->runWithLocale($language, fn () => $this->give($user));
        }
    }

    public function sent(User $user, Request $request): void
    {
        if ($request->request->getBoolean(self::FIELD)) {
            $this->give($user);
        }
    }

    public function choose(User $user, Request $request): void
    {
        if ($this->offered()) {
            $request->request->getBoolean(self::FIELD) ? $this->give($user) : $this->withdraw($user);
        }
    }

    /** @return list<int> */
    public function addressees(): array
    {
        return $this->users->served();
    }

    public function agreed(): int
    {
        return $this->given->agreed(ConsentKind::Advertising);
    }

    public function given(User $user): bool
    {
        return [] !== $this->standing([$user]);
    }

    public function withdraw(User $user): void
    {
        foreach ($this->standing([$user]) as $consent) {
            $consent->withdraw();
        }
        $this->em->flush();
    }

    /**
     * @param list<User|null> $users
     *
     * @return array<int, string>|null
     */
    public function unsubscribes(Event $event, array $users): ?array
    {
        if (!$event instanceof Advertising || !$event->advertising()) {
            return null;
        }

        $urls = [];
        foreach ($this->standing(array_values(array_filter($users))) as $consent) {
            $id = (int) $consent->getUser()->getId();
            $url = $this->entries->url(CabinetEntry::Unsubscribe, ['user' => $id, 'key' => $this->key($id)], true);
            if (null !== $url) {
                $urls[$id] = $url;
            }
        }

        return $urls;
    }

    public function opens(int $user, string $key): bool
    {
        return hash_equals($this->key($user), $key);
    }

    private function give(User $user): void
    {
        if ($this->offered() && !$this->given($user)) {
            $this->consents->accept($user, ConsentKind::Advertising, html_entity_decode(strip_tags($this->text()), \ENT_QUOTES | \ENT_HTML5));
        }
    }

    private function mark(Environment $twig, bool $on): string
    {
        return $twig->render('@Core/consent/advertising.html.twig', ['name' => self::FIELD, 'text' => $this->text(), 'on' => $on]);
    }

    private function text(): string
    {
        $consent = $this->translator->trans('core.advertising.consent');

        return $this->translator->trans('core.advertising.mark', [
            'subjects' => htmlspecialchars(implode(', ', $this->subjects()), \ENT_QUOTES),
            'consent' => $this->consents->legal(Consents::ADVERTISING, $consent) ?: htmlspecialchars($consent, \ENT_QUOTES),
        ]);
    }

    private function key(int $user): string
    {
        return substr($this->secrets->sign('user.'.$user.'.unsubscribe'), 0, self::SIGNATURE);
    }

    /**
     * @param list<User> $users
     *
     * @return list<Consent>
     */
    private function standing(array $users): array
    {
        return $this->given->standing(ConsentKind::Advertising, $users);
    }

    /** @return list<string> */
    private function subjects(): array
    {
        $subjects = [];
        foreach ($this->advertisers as $advertiser) {
            $subject = $advertiser->advertises();
            if (null !== $subject) {
                $subjects[] = $subject->trans($this->translator);
            }
        }

        return $subjects;
    }
}
