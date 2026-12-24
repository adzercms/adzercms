<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Site;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Site\RecordLanguages;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\Site\Fixture\Sign;
use AdzerCMS\Core\Tests\SplitHosts;
use PHPUnit\Framework\Attributes\Group;

final class RecordLanguagesTest extends SchemaTestCase
{
    use Configuration;
    use SplitHosts;

    #[Group('ACMS-CORE-1314')]
    #[Group('ACMS-CORE-1320')]
    public function testRecordSpeaksTheLanguageOfTheZoneAndItsOwnWordsInTheMainOne(): void
    {
        $this->configure([Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en']);
        $zones = self::service(Zones::class);
        $sign = new Sign();
        $sign->speak(self::service(RecordLanguages::class));
        $titles = static fn (): array => [$sign->title(), $zones->within('en', $sign->title(...))];
        self::assertSame(['Мост', 'Мост'], $titles(), 'a text without a translation stays as it is');

        $sign->translate(['en' => ['title' => 'Bridge'], 'ru' => ['title' => 'Мостик']]);

        self::assertSame(['Мост', 'Bridge'], $titles());
    }

    #[Group('ACMS-CORE-1329')]
    public function testLanguagesOfZonesAreOfferedAndTheOthersStayInTheRecord(): void
    {
        $this->configure([Language::NAME => 'en', Field::key(Language::NAME, 'en') => 'en']);
        $languages = self::service(RecordLanguages::class);
        self::assertSame([], array_keys($languages->offered()), 'a zone in the language of the site has nothing to translate');

        $this->configure([Language::NAME => 'ru']);
        self::assertSame(['en'], array_keys($languages->offered()));

        $sign = new Sign();
        $sign->translate(['de' => ['title' => 'Brücke']]);
        $sign->translate($languages->sent(Sign::class, ['en' => ['title' => ' Bridge ', 'text' => '', 'color' => 'red'], 'fr' => ['title' => 'Pont']]));
        self::assertSame(['de' => ['title' => 'Brücke'], 'en' => ['title' => 'Bridge']], $sign->getTranslations());

        $sign->translate($languages->sent(Sign::class, ['en' => ['title' => '']]));
        self::assertSame(['de' => ['title' => 'Brücke']], $sign->getTranslations());
    }

    #[Group('ACMS-CORE-1329')]
    public function testTranslationIsAsLongAsTheTextItself(): void
    {
        $refusals = self::service(RecordLanguages::class)->refusals(Sign::class, ['en' => ['title' => 'Bridges', 'text' => str_repeat('a', 7)], 'de' => ['title' => 'Brücke']], 'row.2');

        self::assertSame(['row.2.en.title'], array_keys($refusals));
    }
}
