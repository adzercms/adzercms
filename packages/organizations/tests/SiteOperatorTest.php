<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Tests;

use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Organizations;
use AdzerCMS\Organizations\Site\ContactsBlock;
use AdzerCMS\Organizations\SiteOperator;
use AdzerCMS\Pages\Pictures;
use PHPUnit\Framework\Attributes\Group;
use Twig\Environment;

final class SiteOperatorTest extends SchemaTestCase
{
    use Configuration;

    private const TEMPLATE = '{% set operator = site_operator() %}{{ operator ? operator.name ~ "|" ~ (operator.phone.mask ?? "-") ~ "|" ~ operator.phone.text ~ "|" ~ operator.phone.href : "none" }}';

    #[Group('ACMS-CORE-1186')]
    #[Group('ACMS-CORE-1165')]
    #[Group('ACMS-CORE-1195')]
    public function testSiteFrameGetsNameAndPhoneOfFirstActiveOperatorOrganizationInFullOrMaskedBySetting(): void
    {
        $twig = self::service(Environment::class);
        self::assertSame('none', $twig->createTemplate(self::TEMPLATE)->render(), 'without an active operator organization there is no operator');

        $organization = new Organization();
        $values = ['name' => 'ООО "Оператор"', 'inn' => '7701234567', 'active' => Toggle::On->value, 'phone' => '8 800 555-35-35'];
        self::assertNull(self::service(Organizations::class)->save($organization, $values + array_map(static fn (): string => '', Organizations::values($organization))));

        self::assertSame('ООО "Оператор"|-|8 800 555-35-35|tel:+78005553535', html_entity_decode($twig->createTemplate(self::TEMPLATE)->render(), \ENT_QUOTES), 'the phone shows in full by default');

        $this->configure([SiteOperator::PHONE_MASKED => Toggle::On->value]);

        self::assertSame(
            'ООО "Оператор"|8 800 ···-··-··|'.base64_encode('8 800 555-35-35').'|'.base64_encode('tel:+78005553535'),
            html_entity_decode($twig->createTemplate(self::TEMPLATE)->render(), \ENT_QUOTES),
            'the setting masks the number and encodes it for the reveal script',
        );
    }

    #[Group('ACMS-CORE-1324')]
    public function testPhoneAndEmailOfTheSiteStandInPlaceOfThoseOfTheOrganization(): void
    {
        $organization = new Organization();
        $values = ['name' => 'Operator LLC', 'inn' => '7701234567', 'active' => Toggle::On->value, 'phone' => '8 800 555-35-35', 'email' => 'info@operator.test'];
        self::assertNull(self::service(Organizations::class)->save($organization, $values + array_map(static fn (): string => '', Organizations::values($organization))));
        $block = self::service(ContactsBlock::class);
        $contacts = static function () use ($block): array {
            $shown = array_column($block->data([], self::service(Pictures::class))['contacts'] ?? [], 'text');
            $described = $block->schema([])['mainEntity'] ?? [];

            return [$shown, [$described['telephone'] ?? null, $described['email'] ?? null]];
        };
        self::assertSame(array_fill(0, 2, ['8 800 555-35-35', 'info@operator.test']), $contacts());

        self::assertNotNull(self::service(Settings::class)->save(self::service(Catalog::class)->fields()[SiteOperator::PHONE], 'call us'), 'the phone of the site is a phone');
        $this->configure([SiteOperator::PHONE => '8 (900) 111-22-33', SiteOperator::EMAIL => 'shop@operator.test']);

        self::assertSame(array_fill(0, 2, ['+7 900 111-22-33', 'shop@operator.test']), $contacts());
    }
}
