<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

/** @phpstan-type Translations array<string, array<string, string>> */
interface TranslatedRecord
{
    /** @return array<string, int|null> */
    public static function translated(): array;

    /** @return Translations */
    public function getTranslations(): array;

    /** @param Translations $translations */
    public function translate(array $translations): void;

    public function speak(RecordLanguages $languages): void;
}
