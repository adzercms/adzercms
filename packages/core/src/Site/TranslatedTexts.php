<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * @phpstan-require-implements TranslatedRecord
 *
 * @phpstan-import-type Translations from TranslatedRecord
 */
trait TranslatedTexts
{
    /** @var Translations|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $translations = null;

    private ?RecordLanguages $languages = null;

    public function speak(RecordLanguages $languages): void
    {
        $this->languages = $languages;
    }

    /** @return Translations */
    public function getTranslations(): array
    {
        return self::filled($this->translations ?? []);
    }

    /** @param Translations $translations */
    public function translate(array $translations): void
    {
        $translated = self::filled([...$this->translations ?? [], ...$translations]);
        if ($translated !== $this->getTranslations()) {
            $this->translations = [] === $translated ? null : $translated;
        }
    }

    private function translation(string $field): ?string
    {
        $language = null === $this->translations ? null : $this->languages?->current();

        return null === $language ? null : $this->translations[$language][$field] ?? null;
    }

    /**
     * @param Translations $translations
     *
     * @return Translations
     */
    private static function filled(array $translations): array
    {
        $filled = [];
        foreach ($translations as $language => $texts) {
            foreach (array_keys(self::translated()) as $field) {
                if ('' !== ($texts[$field] ?? '')) {
                    $filled[$language][$field] = $texts[$field];
                }
            }
        }
        ksort($filled);

        return $filled;
    }
}
