<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Setting;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Contracts\Ui\Scheme;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Text\Markup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Contracts\Service\ResetInterface;

use function Symfony\Component\Translation\t;

final class SettingsTest extends SchemaTestCase
{
    private const TITLE = 'fixture.title';
    private const TOKEN = 'fixture.token';
    private const PAUSE = 'fixture.pause';
    private const COLOR = 'fixture.color';
    private const DATE = 'fixture.date';
    private const EMAIL = 'fixture.email';
    private const PALETTE = 'fixture.palette';
    private const LINES = 'fixture.lines';
    private const MARKUP = 'fixture.markup';
    private const ROWS = 'fixture.rows';
    private const FROM = 'fixture.from';
    private const TO = 'fixture.to';

    #[Group('ACMS-CORE-0050')]
    #[Group('ACMS-US-0004')]
    public function testSavedValueActsOnNextRequest(): void
    {
        $this->save(new Field(self::TITLE, t('Title')), 'Village network');
        self::assertSame('Village network', $this->settings()->get(self::TITLE));

        $this->em->getConnection()->update('setting', ['value' => 'Town network'], ['name' => self::TITLE]);
        self::service(ResetInterface::class, 'services_resetter')->reset();

        self::assertSame('Town network', $this->settings()->get(self::TITLE));
    }

    #[Group('ACMS-CORE-0058')]
    #[Group('ACMS-US-0004')]
    public function testSecretIsStoredEncrypted(): void
    {
        $this->save(new Field(self::TOKEN, t('Token'), Type::Secret), 'bank-token');
        self::service(ResetInterface::class, 'services_resetter')->reset();

        $stored = $this->em->getConnection()->fetchOne('SELECT value FROM setting WHERE name = ?', [self::TOKEN]);
        self::assertIsString($stored);
        self::assertStringNotContainsString('bank-token', $stored);
        self::assertSame('bank-token', $this->settings()->get(self::TOKEN));
    }

    #[Group('ACMS-CORE-0161')]
    #[Group('ACMS-US-0004')]
    public function testEmptySecretKeepsStoredOne(): void
    {
        $token = new Field(self::TOKEN, t('Token'), Type::Secret);
        $this->save($token, 'bank-token');
        $this->save($token, ' ');

        self::assertSame('bank-token', $this->settings()->get(self::TOKEN));
    }

    #[Group('ACMS-CORE-0050')]
    #[Group('ACMS-US-0004')]
    public function testMissingValueFallsBackToDefault(): void
    {
        self::assertSame(7, $this->settings()->int(self::PAUSE, 7));

        $this->save(new Field(self::PAUSE, t('Pause')), '0');
        self::assertSame(0, $this->settings()->int(self::PAUSE, 7), 'a stored zero is a value');
    }

    #[Group('ACMS-CORE-1068')]
    #[Group('ACMS-US-0004')]
    public function testColorIsKeptAsLowercaseHex(): void
    {
        $color = new Field(self::COLOR, t('Color'), Type::Color);
        $this->save($color, '#C8F031');

        self::assertNotNull($this->settings()->save($color, 'lime'));
        self::assertSame('#c8f031', $this->settings()->get(self::COLOR));
    }

    #[Group('ACMS-CORE-1266')]
    #[Group('ACMS-US-0004')]
    public function testEmailIsKeptAsContact(): void
    {
        $email = new Field(self::EMAIL, t('Email'), Type::Email);
        $this->save($email, ' Office@Example.org ');

        self::assertNotNull($this->settings()->save($email, 'office@'));
        self::assertSame('office@example.org', $this->settings()->get(self::EMAIL));
    }

    #[Group('ACMS-CORE-1163')]
    #[Group('ACMS-US-0004')]
    public function testDateIsKeptAsCalendarDay(): void
    {
        $date = new Field(self::DATE, t('Date'), Type::Date);
        $this->save($date, '2026-11-13');

        foreach (['13.11.2026', '2026-02-30'] as $wrong) {
            self::assertNotNull($this->settings()->save($date, $wrong), $wrong);
        }
        self::assertSame('2026-11-13', $this->settings()->get(self::DATE));
    }

    #[Group('ACMS-CORE-1070')]
    #[Group('ACMS-US-0004')]
    public function testLinesKeepTrimmedNonEmptyLines(): void
    {
        $this->save(new Field(self::LINES, t('Lines'), Type::Lines), "  Daily backups \r\n\n\tDDoS protection\n ");

        self::assertSame(['Daily backups', 'DDoS protection'], $this->settings()->lines(self::LINES));
        self::assertSame([], $this->settings()->lines(self::TITLE));
    }

    #[Group('ACMS-CORE-1095')]
    #[Group('ACMS-US-0004')]
    public function testMarkupKeepsTextAsEnteredAndShowsItWithoutRawHtmlAndUnsafeLinks(): void
    {
        $text = "  # Plans\n\n**Now** <script>alert(1)</script> [pay](javascript:alert(1)) [site](https://example.com)\n\n- one\n";
        $this->save(new Field(self::MARKUP, t('Markup'), Type::Markup), $text);
        self::assertSame($text, $this->settings()->get(self::MARKUP));

        $html = self::service(Markup::class)->html($text);
        self::assertStringContainsString('<h1>Plans</h1>', $html);
        self::assertStringContainsString('<strong>Now</strong>', $html);
        self::assertStringContainsString('<a href="https://example.com">site</a>', $html);
        self::assertStringContainsString('<li>one</li>', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('javascript:', $html);
    }

    #[Group('ACMS-CORE-1096')]
    #[Group('ACMS-US-0004')]
    public function testRowsKeepFilledRowsKeyedByTheirFieldsInEnteredOrder(): void
    {
        $rows = new Field(self::ROWS, t('Questions'), Type::Rows, fields: [new Field('question', t('Question')), new Field('pause', t('Pause'), Type::Time)]);
        $this->save($rows, json_encode([
            ['question' => ' Is there a trial? ', 'pause' => '', 'extra' => 'dropped'],
            ['question' => '', 'pause' => ' '],
            ['pause' => '9:05'],
        ], \JSON_THROW_ON_ERROR));

        self::assertSame([['question' => 'Is there a trial?', 'pause' => ''], ['question' => '', 'pause' => '09:05']], $this->settings()->entries($rows));
        self::assertNotNull($this->settings()->save($rows, '[{"pause": "25:00"}]'), 'a cell takes the check of its field');
        self::assertNotNull($this->settings()->save($rows, '{"question": "Why?"}'), 'the value is a list of rows');

        $this->save($rows, '[{"question": " "}]');
        self::assertSame([], $this->settings()->entries($rows), 'no filled row removes the setting');
    }

    #[Group('ACMS-CORE-1069')]
    #[Group('ACMS-US-0004')]
    public function testPaletteKeepsSchemeKeyOrOwnColorAndFallsBackToFirstScheme(): void
    {
        [$sea, $sand] = [new Scheme('sea', t('Sea'), '#0066cc'), new Scheme('sand', t('Sand'), '#c2a14d')];
        $palette = new Field(self::PALETTE, t('Palette'), Type::Palette, schemes: [$sea, $sand]);
        self::assertSame($sea, $this->settings()->palette($palette), 'an empty setting takes the first scheme');

        $this->save($palette, 'sand');
        self::assertSame($sand, $this->settings()->palette($palette));

        $this->save($palette, '#C8F031');
        self::assertNotNull($this->settings()->save($palette, 'lime'));
        self::assertSame('#c8f031', $this->settings()->palette($palette));

        $this->em->getConnection()->update('setting', ['value' => 'dune'], ['name' => self::PALETTE]);
        self::service(ResetInterface::class, 'services_resetter')->reset();
        self::assertSame($sea, $this->settings()->palette($palette), 'a scheme of another theme gives way to the first scheme');
    }

    /** @return iterable<string, array{string, string, string, bool}> */
    public static function windows(): iterable
    {
        yield 'a day window takes its start' => ['09:00', '22:00', '09:00', true];
        yield 'a day window ends before its end' => ['09:00', '22:00', '22:00', false];
        yield 'a night window takes the evening' => ['22:00', '07:00', '23:30', true];
        yield 'a night window takes the morning before its end' => ['22:00', '07:00', '06:59', true];
        yield 'a night window leaves the day out' => ['22:00', '07:00', '12:00', false];
        yield 'equal bounds give no window' => ['09:00', '09:00', '09:00', false];
        yield 'an unset bound gives no window' => ['', '07:00', '03:00', false];
    }

    #[DataProvider('windows')]
    #[Group('ACMS-CORE-1197')]
    public function testMomentIsWithinTimeWindowAcrossMidnight(string $from, string $to, string $at, bool $within): void
    {
        $this->save(new Field(self::FROM, t('From'), Type::Time), $from);
        $this->save(new Field(self::TO, t('To'), Type::Time), $to);

        self::assertSame($within, $this->settings()->within(self::FROM, self::TO, new \DateTimeImmutable('2026-11-19 '.$at)));
    }

    #[Group('ACMS-CORE-0161')]
    public function testEmptyValueRemovesSetting(): void
    {
        $title = new Field(self::TITLE, t('Title'));
        $this->save($title, 'Village network');
        $this->save($title, ' ');

        self::assertSame('', $this->settings()->get(self::TITLE));
        self::assertFalse($this->em->getConnection()->fetchOne('SELECT 1 FROM setting WHERE name = ?', [self::TITLE]));
    }

    private function save(Field $field, string $value): void
    {
        $this->settings()->save($field, $value);
        $this->em->flush();
    }

    private function settings(): Settings
    {
        return self::service(Settings::class);
    }
}
