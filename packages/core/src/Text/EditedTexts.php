<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Text;

use AdzerCMS\Core\Entity\Text;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Service\ResetInterface;

final class EditedTexts implements ResetInterface
{
    private const KEY = 'adzercms.texts.';
    private const LIFETIME = 3600;

    /** @var array<string, array<string, array<string, string>>>|null */
    private ?array $stored = null;

    /** @param list<string> $locales */
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire(env: 'DATABASE_URL')]
        private readonly string $database,
        #[Autowire(service: 'translator.default')]
        private readonly Translator $translator,
        #[Autowire(param: 'kernel.enabled_locales')]
        private readonly array $locales,
        private readonly CacheInterface $cache,
    ) {
    }

    /** @return array<string, array<string, string>> */
    public function of(string $locale): array
    {
        $this->apply();

        return $this->stored[$locale] ?? [];
    }

    public function apply(): void
    {
        if (null !== $this->stored) {
            return;
        }

        $this->stored = $this->read();
        if ([] === $this->stored) {
            return;
        }

        foreach ($this->locales as $locale) {
            $this->translator->getCatalogue($locale);
        }
        foreach ($this->locales as $locale) {
            for ($catalogue = $this->translator->getCatalogue($locale); null !== $catalogue; $catalogue = $catalogue->getFallbackCatalogue()) {
                self::edit($catalogue, $this->stored[$catalogue->getLocale()] ?? []);
            }
        }
    }

    public function forget(): void
    {
        $this->cache->delete($this->key());
        $this->reset();
    }

    public function reset(): void
    {
        if ([] !== ($this->stored ?? [])) {
            $this->translator->setFallbackLocales($this->translator->getFallbackLocales());
        }
        $this->stored = null;
    }

    /** @param array<string, array<string, string>> $texts */
    private static function edit(MessageCatalogueInterface $catalogue, array $texts): void
    {
        foreach ($texts as $domain => $messages) {
            $formatted = $domain.MessageCatalogue::INTL_DOMAIN_SUFFIX;
            foreach ($messages as $message => $value) {
                $plain = $catalogue->defines($message, $domain) && !$catalogue->defines($message, $formatted);
                $catalogue->add([$message => $value], $plain ? $domain : $formatted);
            }
        }
    }

    /** @return array<string, array<string, array<string, string>>> */
    private function read(): array
    {
        if ('' === $this->database) {
            return [];
        }

        try {
            return $this->cache->get($this->key(), function (ItemInterface $snapshot): array {
                $snapshot->expiresAfter(self::LIFETIME);

                return $this->select();
            });
        } catch (ConnectionException|TableNotFoundException) {
            return [];
        }
    }

    private function key(): string
    {
        return self::KEY.hash('xxh128', $this->database);
    }

    /** @return array<string, array<string, array<string, string>>> */
    private function select(): array
    {
        $stored = [];
        foreach ($this->em->createQuery(\sprintf('SELECT t.locale, t.domain, t.message, t.value FROM %s t', Text::class))->getArrayResult() as $text) {
            $stored[$text['locale']][$text['domain']][$text['message']] = $text['value'];
        }

        return $stored;
    }
}
