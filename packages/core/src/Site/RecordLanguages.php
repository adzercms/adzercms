<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\LanguageName;
use AdzerCMS\Core\Setting\Language;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

/** @phpstan-import-type Translations from TranslatedRecord */
#[AsDoctrineListener(event: Events::postLoad)]
#[AsDoctrineListener(event: Events::prePersist)]
final readonly class RecordLanguages
{
    public const string FIELD = 'translations';

    public function __construct(private Zones $zones, private Language $language)
    {
    }

    public function postLoad(PostLoadEventArgs $args): void
    {
        $this->teach($args->getObject());
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $this->teach($args->getObject());
    }

    private function teach(object $record): void
    {
        if ($record instanceof TranslatedRecord) {
            $record->speak($this);
        }
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function changed(TranslatedRecord $record, array $changes): array
    {
        /** @var array{Translations|null, Translations|null}|null $change */
        $change = $changes[self::FIELD] ?? null;
        unset($changes[self::FIELD]);
        foreach (null === $change ? [] : array_keys(($change[0] ?? []) + ($change[1] ?? [])) as $language) {
            foreach (array_keys($record::translated()) as $field) {
                $changes[self::FIELD.'.'.$language.'.'.$field] = [$change[0][$language][$field] ?? null, $change[1][$language][$field] ?? null];
            }
        }

        return $changes;
    }

    /** @return array{?LanguageName, string} */
    public static function named(string $field): array
    {
        [$place, $language, $name] = explode('.', $field, 3) + [1 => null, 2 => null];

        return self::FIELD === $place && null !== $language && null !== $name ? [new LanguageName($language), $name] : [null, $field];
    }

    public function current(): ?string
    {
        return null === $this->zones->current() ? null : $this->language->instance();
    }

    /** @param Translations|null $translations */
    public function translation(?array $translations, string $field): ?string
    {
        $language = null === $translations ? null : $this->current();

        return null === $language ? null : $translations[$language][$field] ?? null;
    }

    /** @return array<string, LanguageName> */
    #[AsTwigFunction('record_languages')]
    public function offered(): array
    {
        $languages = \array_slice(array_keys($this->zones->within(null, $this->language->zones(...))), 1);

        return array_combine($languages, array_map(static fn (string $language): LanguageName => new LanguageName($language), $languages));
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
