<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Setting;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Entity\Setting;
use AdzerCMS\Core\Module\Bundles;
use AdzerCMS\Core\Module\Store;
use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Notice\QuietHours;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Setting\Keychain;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Notice\Fixture\Relay\RelayGateway;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\Setting\Fixture\Shop;
use AdzerCMS\Core\Ui\Fragments;
use AdzerCMS\Core\Ui\Owners;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Command\Command;

use function Symfony\Component\Translation\t;

final class SettingCommandTest extends SchemaTestCase
{
    use Browser;
    use Configuration;

    #[Group('ACMS-CORE-0056')]
    public function testCommandSavesFieldOfOwnerAndListsCatalog(): void
    {
        $save = self::command('adzercms:setting');
        self::assertSame(Command::SUCCESS, $save->execute(['name' => Shop::TITLE, 'value' => 'Bridge shop']));

        $read = self::command('adzercms:setting');
        $read->execute(['name' => Shop::TITLE]);
        self::assertSame('Bridge shop', trim($read->getDisplay()));
        self::assertSame(Command::INVALID, $read->execute(['name' => 'shop.unknown'], ['capture_stderr_separately' => true]));
        self::assertSame(['', true], [$read->getDisplay(), str_contains($read->getErrorOutput(), 'shop.unknown')], 'a refusal is not a value');

        $listing = self::command('adzercms:setting');
        $listing->execute([]);
        self::assertMatchesRegularExpression('~shop\.title\s+Shop title\s+Bridge shop~', $listing->getDisplay());
        self::assertMatchesRegularExpression('~shop\.phone\s+Shop phone\s+—~', $listing->getDisplay());
    }

    #[Group('ACMS-CORE-0056')]
    public function testListingTellsSwitchedOffFromUnset(): void
    {
        $this->configure([RelayGateway::SETTINGS.Switches::ENABLED => '0']);

        $listing = self::command('adzercms:setting');
        $listing->execute([]);
        self::assertMatchesRegularExpression('~sms\.relay\.enabled\s+Active\s+0\s*$~m', $listing->getDisplay(), 'a switched off toggle shows its value');
        self::assertMatchesRegularExpression('~sms\.relay\.sender\s+Relay sender\s+—\s*$~m', $listing->getDisplay());
    }

    #[Group('ACMS-CORE-0042')]
    public function testPlainSettingTakesStdinAsArgument(): void
    {
        $piped = self::command('adzercms:setting');
        $piped->setInputs(['River shop']);

        self::assertSame(Command::SUCCESS, $piped->execute(['name' => Shop::TITLE, '--stdin' => true]));
        self::assertSame('River shop', self::service(Settings::class)->get(Shop::TITLE));
    }

    #[Group('ACMS-CORE-0042')]
    #[Group('ACMS-CORE-0058')]
    public function testSecretComesOnlyThroughStdinAndIsNotShown(): void
    {
        $argued = self::command('adzercms:setting');
        self::assertSame(Command::INVALID, $argued->execute(['name' => Shop::TOKEN, 'value' => 'in-argument']));
        self::assertSame('', self::service(Settings::class)->get(Shop::TOKEN), 'secret by argument is not saved');

        $piped = self::command('adzercms:setting');
        $piped->setInputs(['till-token']);
        self::assertSame(Command::SUCCESS, $piped->execute(['name' => Shop::TOKEN, '--stdin' => true]));
        self::assertSame('till-token', self::service(Settings::class)->get(Shop::TOKEN));

        $listing = self::command('adzercms:setting');
        $listing->execute([]);
        self::assertMatchesRegularExpression('~shop\.token\s+Till token\s+set~', $listing->getDisplay());
        self::assertStringNotContainsString('till-token', $listing->getDisplay().$piped->getDisplay());
    }

    /** @param array<string, string|bool> $arguments */
    #[Group('ACMS-CORE-0161')]
    #[TestWith([['--stdin' => true]], 'empty stdin')]
    #[TestWith([['value' => '']], 'empty argument')]
    public function testEmptyValueRemovesSecret(array $arguments): void
    {
        $piped = self::command('adzercms:setting');
        $piped->setInputs(['till-token']);
        $piped->execute(['name' => Shop::TOKEN, '--stdin' => true]);

        $emptied = self::command('adzercms:setting');
        $emptied->setInputs(['']);

        self::assertSame(Command::SUCCESS, $emptied->execute(['name' => Shop::TOKEN] + $arguments));
        self::assertSame('', self::service(Settings::class)->get(Shop::TOKEN));
    }

    #[Group('ACMS-CORE-0062')]
    public function testContainerComesByPathWithPasswordFromStdin(): void
    {
        $path = $this->scratchFile('till.p12', $this->container())->getPathname();
        $field = self::service(Catalog::class)->fields()[Shop::CERTIFICATE];
        $keychain = self::service(Keychain::class);

        $argued = self::command('adzercms:setting');
        self::assertSame(Command::INVALID, $argued->execute(['name' => Shop::CERTIFICATE, 'value' => $path]), 'a container without a piped password is refused');

        $wrong = self::command('adzercms:setting');
        $wrong->setInputs(['other-password']);
        self::assertSame(Command::INVALID, $wrong->execute(['name' => Shop::CERTIFICATE, 'value' => $path, '--stdin' => true]));
        self::assertNull($keychain->client($field));

        $piped = self::command('adzercms:setting');
        $piped->setInputs([self::CONTAINER_PASSWORD]);
        self::assertSame(Command::SUCCESS, $piped->execute(['name' => Shop::CERTIFICATE, 'value' => $path, '--stdin' => true]));
        self::assertSame('till.p12', self::service(Settings::class)->get(Shop::CERTIFICATE));
        self::assertNotNull($keychain->client($field));
        self::assertStringNotContainsString(self::CONTAINER_PASSWORD, $piped->getDisplay());

        self::assertSame(Command::SUCCESS, self::command('adzercms:setting')->execute(['name' => Shop::CERTIFICATE, 'value' => '']));
        self::assertNull($keychain->client($field), 'an empty value removes the files');
    }

    #[Group('ACMS-CORE-1015')]
    public function testExportedRowsComeBackOnEmptyBaseAndUndecryptedSecretRefusesWholeImport(): void
    {
        $this->configure([Shop::TITLE => 'Bridge shop']);
        $piped = self::command('adzercms:setting');
        $piped->setInputs(['till-token']);
        $piped->execute(['name' => Shop::TOKEN, '--stdin' => true]);

        $export = self::command('adzercms:setting');
        self::assertSame(Command::SUCCESS, $export->execute(['--export' => true]));
        $rows = json_decode($export->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('till-token', $export->getDisplay(), 'a secret leaves encrypted');

        $this->em->getConnection()->executeStatement(\sprintf('DELETE FROM %s', Setting::TABLE));
        $this->em->clear();
        self::service(Settings::class)->reset();

        $damaged = self::command('adzercms:setting');
        $damaged->setInputs([json_encode([Shop::TITLE => 'Other shop', Shop::TOKEN => 'secret:'.base64_encode(str_repeat('x', 64))], \JSON_THROW_ON_ERROR)]);
        self::assertSame(Command::INVALID, $damaged->execute(['--import' => true]));
        self::assertStringContainsString(Shop::TOKEN, $damaged->getDisplay());
        self::assertSame('', self::service(Settings::class)->get(Shop::TITLE), 'nothing is written beside an undecrypted secret');

        $import = self::command('adzercms:setting');
        $import->setInputs([json_encode($rows, \JSON_THROW_ON_ERROR)]);
        self::assertSame(Command::SUCCESS, $import->execute(['--import' => true]));
        self::assertSame(['Bridge shop', 'till-token'], [self::service(Settings::class)->get(Shop::TITLE), self::service(Settings::class)->get(Shop::TOKEN)]);
    }

    #[Group('ACMS-CORE-1066')]
    public function testTimeIsRefusedOutsideDayAndStoredPadded(): void
    {
        $wrong = self::command('adzercms:setting');
        self::assertSame(Command::INVALID, $wrong->execute(['name' => QuietHours::FROM, 'value' => '24:00']));
        self::assertStringContainsString(self::phrase('core.setting.time', ['field' => self::phrase('core.setting.notice_quiet_from')]), $wrong->getDisplay());
        self::assertSame('', self::service(Settings::class)->get(QuietHours::FROM), 'a refused time is not saved');

        self::assertSame(Command::SUCCESS, self::command('adzercms:setting')->execute(['name' => QuietHours::FROM, 'value' => '7:05']));
        self::assertSame('07:05', self::service(Settings::class)->get(QuietHours::FROM));
    }

    #[Group('ACMS-CORE-1145')]
    public function testAddressIsRefusedOutsideWeb(): void
    {
        $wrong = self::command('adzercms:setting');
        self::assertSame(Command::INVALID, $wrong->execute(['name' => Store::NAME, 'value' => 'ftp://store.acme.test']));
        self::assertStringContainsString(self::phrase('core.setting.url', ['field' => self::phrase('core.setting.store')]), $wrong->getDisplay());

        self::assertSame(Command::SUCCESS, self::command('adzercms:setting')->execute(['name' => Store::NAME, 'value' => 'https://store.acme.test/store.json']));
        self::assertSame('https://store.acme.test/store.json', self::service(Settings::class)->get(Store::NAME));
    }

    #[Group('ACMS-CORE-0057')]
    public function testValueRefusedByRuleOfOwnerIsNotSaved(): void
    {
        $wrong = self::command('adzercms:setting');
        self::assertSame(Command::INVALID, $wrong->execute(['name' => Shop::PHONE, 'value' => 'call us']));
        self::assertStringContainsString(Shop::DIGITS, $wrong->getDisplay(), 'the reason is named');
        self::assertSame('', self::service(Settings::class)->get(Shop::PHONE), 'the refused value does not reach the base');

        self::assertSame(Command::SUCCESS, self::command('adzercms:setting')->execute(['name' => Shop::PHONE, 'value' => '79990001122']));
        self::assertSame('79990001122', self::service(Settings::class)->get(Shop::PHONE));
    }

    #[Group('ACMS-CORE-1067')]
    public function testToggleTakesOnlyOnOrOff(): void
    {
        $enabled = RelayGateway::SETTINGS.Switches::ENABLED;
        $wrong = self::command('adzercms:setting');
        self::assertSame(Command::INVALID, $wrong->execute(['name' => $enabled, 'value' => 'yes']));
        self::assertStringContainsString('Active takes 1 to switch on or 0 to switch off', $wrong->getDisplay());

        self::assertSame(Command::SUCCESS, self::command('adzercms:setting')->execute(['name' => $enabled, 'value' => '1']));
        self::assertTrue(self::service(Settings::class)->on($enabled));
    }

    #[Group('ACMS-CORE-0056')]
    public function testUnknownKeyIsRefusedWithAvailable(): void
    {
        $command = self::command('adzercms:setting');

        self::assertSame(Command::INVALID, $command->execute(['name' => 'shop.nope', 'value' => '1']));
        self::assertStringContainsString(Shop::PHONE, $command->getDisplay());
    }

    #[Group('ACMS-CORE-0053')]
    public function testKeyOfTwoOwnersStopsCatalog(): void
    {
        $twin = new class implements Owner {
            public function settingFields(): array
            {
                return [new Field(Shop::TITLE, t('Title'))];
            }
        };

        $this->expectExceptionObject(new \LogicException('setting key shop.title is declared by two owners'));

        (new Catalog([new Shop(), $twin], new Bundles([]), new Fragments(new Owners([], [])), new Hosts(null, 'https://example.org')))->fields();
    }

    #[Group('ACMS-CORE-1164')]
    public function testPhotoCellOfSettingStopsCatalog(): void
    {
        $gallery = new class implements Owner {
            public function settingFields(): array
            {
                return [new Field('shop.gallery', t('Gallery'), Type::Rows, fields: [new Field('photo', t('Photo'), Type::Photo)])];
            }
        };

        $this->expectExceptionObject(new \LogicException('setting key shop.gallery: a photo cell of a group of rows belongs to page block types'));

        (new Catalog([$gallery], new Bundles([]), new Fragments(new Owners([], [])), new Hosts(null, 'https://example.org')))->fields();
    }
}
