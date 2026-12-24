<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Setting;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Account\LanguageName;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\ZonedRecord;
use AdzerCMS\Core\Site\Zones;
use Doctrine\DBAL\Exception as DatabaseFailure;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\LocaleSwitcher;

use function Symfony\Component\Translation\t;

#[AsTaggedItem(priority: 1)]
final class Language implements Owner
{
    public const NAME = 'brand.language';
    public const VISITOR = '_visitor_language';

    /** @param list<string> $locales */
    public function __construct(
        private readonly Settings $settings,
        private readonly LocaleSwitcher $switcher,
        private readonly Security $security,
        private readonly Hosts $hosts,
        private readonly Zones $zones,
        #[Autowire(param: 'kernel.enabled_locales')] private readonly array $locales,
        #[Autowire(param: 'kernel.default_locale')] private readonly string $default,
    ) {
    }

    public function settingFields(): array
    {
        return [new Field(self::NAME, t('core.setting.language'), Type::Choice, choices: $this->choices(), page: Page::General, zoned: true)];
    }

    /** @return array<string, LanguageName> */
    public function choices(): array
    {
        $locales = array_values(array_unique($this->locales));

        return array_combine($locales, array_map(static fn (string $locale): LanguageName => new LanguageName($locale), $locales));
    }

    public function instance(): string
    {
        return $this->known($this->settings->get(self::NAME)) ?? $this->default;
    }

    /** @return array<string, ?string> */
    public function zones(): array
    {
        $zones = [];
        foreach ([$this->zones->current(), null, ...$this->hosts->zones()] as $zone) {
            $zones += [$this->zones->within($zone, $this->instance(...)) => $zone];
        }

        return $zones;
    }

    public function of(User $user): string
    {
        return $this->heard($user, $user);
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function speak(?User $user, callable $callback, ?ZonedRecord $subject = null): mixed
    {
        $record = $subject ?? $user;

        return null === $record ? $callback() : $this->switcher->runWithLocale($this->heard($user, $record), $callback);
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function within(?string $zone, callable $callback): mixed
    {
        return $this->zones->within($zone, fn (): mixed => $this->switcher->runWithLocale($this->instance(), $callback));
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
    public function onRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->choose($event->getRequest());
        }
    }

    #[AsEventListener(event: KernelEvents::EXCEPTION)]
    public function onException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        try {
            $this->choose($event->getRequest());
        } catch (DatabaseFailure) {
            return;
        }
    }

    private function choose(Request $request): void
    {
        $site = $request->attributes->has('_route')
            ? Hosts::SITE === $request->attributes->get(Hosts::ROLE) && !$request->attributes->getBoolean(self::VISITOR)
            : $this->hosts->isSite($request->getHost());
        $user = $site || $request->attributes->getBoolean('_stateless') ? null : $this->security->getUser();
        $locale = match (true) {
            $site => $this->instance(),
            $user instanceof User => $this->known($user->getLanguage()) ?? $this->instance(),
            [] !== $this->hosts->zones() && $this->hosts->joined($request->getHost()) => $this->instance(),
            default => (string) $request->getPreferredLanguage([$this->instance(), ...$this->locales]),
        };

        $request->setLocale($locale);
        $this->switcher->setLocale($locale);
    }

    #[AsEventListener(event: ConsoleEvents::COMMAND)]
    public function onCommand(): void
    {
        try {
            $locale = $this->instance();
        } catch (DatabaseFailure) {
            return;
        }

        $this->switcher->setLocale($locale);
    }

    private function heard(?User $user, ZonedRecord $record): string
    {
        return $this->known($user?->getLanguage()) ?? $this->zones->within($record->getZone(), $this->instance(...));
    }

    private function known(?string $locale): ?string
    {
        return \in_array($locale, $this->locales, true) ? $locale : null;
    }
}
