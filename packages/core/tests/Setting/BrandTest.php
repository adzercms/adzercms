<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Setting;

use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Setting\Images;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

final class BrandTest extends SchemaTestCase
{
    use Configuration;

    /** @return iterable<string, array{?string, string}> */
    public static function addresses(): iterable
    {
        yield 'the site on its own domain' => ['https://xn--e1afmkfd.xn--80akhbyknj4f', 'пример.испытание'];
        yield 'one address of the instance' => [null, 'my.example.org'];
    }

    #[Group('ACMS-UI-0203')]
    #[DataProvider('addresses')]
    public function testSiteWithoutNameGoesByItsHost(?string $site, string $host): void
    {
        $brand = new Brand(
            self::service(Settings::class),
            self::service(Images::class),
            self::service(UrlGeneratorInterface::class),
            self::service(Security::class),
            self::service(RequestStack::class),
            new Zones(new Hosts($site, 'https://my.example.org'), new RequestContext()),
            [],
        );
        self::assertSame($host, $brand->title());

        $this->configure([Brand::TITLE => 'Village network']);
        self::assertSame('Village network', $brand->title());
    }
}
