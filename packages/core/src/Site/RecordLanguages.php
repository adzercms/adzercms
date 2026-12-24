<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\LanguageName;
use AdzerCMS\Core\Setting\Language;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Events;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

/** @phpstan-import-type Translations from TranslatedRecord */
#[AsDoctrineListener(event: Events::postLoad)]
final readonly class RecordLanguages
{
    public const string FIELD = 'translations';

    public function __construct(private Hosts $hosts, private Zones $zones, private Language $language)
    {
    }

    public function postLoad(PostLoadEventArgs $args): void
    {
        $record = $args->getObject();
        if ($record instanceof TranslatedRecord) {
            $record->speak($this);
        }
    }

    public function current(): ?string
    {
        return null === $this->zones->current() ? null : $this->language->instance();
    }

    /** @return array<string, LanguageName> */
    #[AsTwigFunction('record_languages')]
    public function offered(): array
    {
        $languages = [];
        foreach ($this->hosts->zones() as $zone) {
            $language = $this->zones->within($zone, $this->language->instance(...));
            $languages[$language] = new LanguageName($language);
        }
        unset($languages[$this->zones->within(null, $this->language->instance(...))]);

        return $languages;
    }

    /**
     * @param class-string<TranslatedRecord> $record
     *
     * @return Translations
     */
    public function sent(string $record, mixed $input): array
    {
        $translations = [];
        foreach (\is_array($input) ? array_intersect_key($input, $this->offered()) : [] as $language => $texts) {
            foreach (array_keys($record::translated()) as $field) {
                $text = \is_array($texts) ? $texts[$field] ?? null : null;
                $translations[(string) $language][$field] = \is_string($text) ? trim($text) : '';
            }
        }

        return $translations;
    }

    /**
     * @param class-string<TranslatedRecord> $record
     * @param Translations                   $translations
     *
     * @return array<string, Refusal>
     */
    public function refusals(string $record, array $translations, string $place = self::FIELD): array
    {
        $refusals = [];
        foreach ($translations as $language => $texts) {
            foreach ($record::translated() as $field => $limit) {
                if (null !== $limit && mb_strlen($texts[$field] ?? '') > $limit) {
                    $refusals[$place.'.'.$language.'.'.$field] = new Refusal(t('core.form.translation', ['limit' => $limit]));
                }
            }
        }

        return $refusals;
    }
}
