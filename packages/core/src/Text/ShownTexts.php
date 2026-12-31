<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Text;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpKernel\CacheWarmer\WarmableInterface;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsDecorator('translator')]
final class ShownTexts implements TranslatorInterface, TranslatorBagInterface, LocaleAwareInterface, WarmableInterface, ResetInterface
{
    private const DOMAIN = 'messages';

    /** @var list<array<string, array{string, string}>> */
    private array $shown = [];

    public function __construct(
        #[AutowireDecorated]
        private readonly TranslatorInterface&TranslatorBagInterface&LocaleAwareInterface $translator,
        private readonly EditedTexts $edited,
    ) {
    }

    public function open(): void
    {
        $this->shown[] = [];
    }

    /** @return list<array{string, string}> */
    public function close(): array
    {
        return array_values(array_pop($this->shown) ?? []);
    }

    /** @param array<array-key, mixed> $parameters */
    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        $this->show($id, $domain, $locale);

        return $this->translator->trans($id, $parameters, $domain, $locale);
    }

    // ACMS-UI-0283
    public function pattern(string $id): string
    {
        $this->show($id, null, null);

        return $this->translator->getCatalogue()->get($id, self::DOMAIN);
    }

    private function show(string $id, ?string $domain, ?string $locale): void
    {
        $this->edited->apply();
        $top = array_key_last($this->shown);
        if (null === $top) {
            return;
        }

        $plain = str_replace(MessageCatalogue::INTL_DOMAIN_SUFFIX, '', $domain ?? self::DOMAIN);
        if ($this->translator->getCatalogue($locale)->has($id, $plain)) {
            $this->shown[$top][$plain."\0".$id] = [$plain, $id];
        }
    }

    public function getCatalogue(?string $locale = null): MessageCatalogueInterface
    {
        $this->edited->apply();

        return $this->translator->getCatalogue($locale);
    }

    /** @return MessageCatalogueInterface[] */
    public function getCatalogues(): array
    {
        $this->edited->apply();

        return $this->translator->getCatalogues();
    }

    public function setLocale(string $locale): void
    {
        $this->translator->setLocale($locale);
    }

    public function getLocale(): string
    {
        return $this->translator->getLocale();
    }

    /** @return string[] */
    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        return $this->translator instanceof WarmableInterface ? $this->translator->warmUp($cacheDir, $buildDir) : [];
    }

    public function reset(): void
    {
        $this->shown = [];
    }
}
