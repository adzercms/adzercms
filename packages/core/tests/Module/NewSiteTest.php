<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Module;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Module\Catalog;
use AdzerCMS\Core\Module\NewSite;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('ACMS-CORE-1267')]
final class NewSiteTest extends SchemaTestCase
{
    use CatalogAnswers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->answerCatalog();
        $this->listed(['acme/account', 'acme/bill', 'acme/pay', 'acme/paper', 'acme/look', 'acme/ink', 'acme/laser', 'acme/print', 'acme/void']);
        $this->offer('acme/account', '1.0.0');
        $this->offer('acme/pay', '1.0.0');
        $this->offer('acme/bill', '1.0.0');
        $this->offer('acme/print', '1.0.0');
        $this->offer('acme/void', '1.0.0');
        $this->offer('acme/paper', '1.0.0', provide: ['adzercms/pdf-implementation' => '1.0.0']);
        $this->offer('acme/ink', '1.0.0', provide: ['adzercms/sms-implementation' => '1.0.0']);
        $this->offer('acme/laser', '1.0.0', provide: ['adzercms/sms-implementation' => '1.0.0']);
        $this->offer('acme/look', '1.0.0', provide: ['adzercms/theme-implementation' => '1.0.0']);
        $this->needs('acme/account', 'php', 'adzercms/core', 'adzercms/theme-implementation', 'acme/pay');
        $this->needs('acme/pay', 'adzercms/contracts');
        $this->needs('acme/bill', 'acme/account', 'adzercms/pdf-implementation');
        $this->needs('acme/print', 'adzercms/sms-implementation');
        $this->needs('acme/void', 'adzercms/absent-implementation');
        self::command('adzercms:modules')->execute([]);
    }

    public function testFeatureModulesOfPackagistAreOfferedBesideThoseOfTheTemplate(): void
    {
        $offered = array_column(self::site()->modules(), 'name');

        self::assertSame(['acme/account', 'acme/bill', 'acme/pay', 'acme/print', 'acme/void'], array_values(array_filter($offered, static fn (string $name): bool => str_starts_with($name, 'acme/'))));
        self::assertSame([], array_intersect(NewSite::HELD, $offered));
    }

    /**
     * @param list<string>        $chosen
     * @param list<string>|string $composed
     */
    #[DataProvider('choices')]
    public function testCompositionPutsRequirementsFirstAndClosesKindsByTheOnlyModule(array $chosen, array|string $composed): void
    {
        $composition = self::site()->composition($chosen);

        if ($composition instanceof Refusal) {
            $composition = $composition->reason->trans(self::service(TranslatorInterface::class), 'en');
        }

        self::assertSame($composed, $composition);
    }

    /** @return iterable<string, array{list<string>, list<string>|string}> */
    public static function choices(): iterable
    {
        yield 'nothing' => [[], []];
        yield 'requirements of requirements and the only module of a kind' => [['acme/bill'], ['acme/pay', 'acme/account', 'acme/paper', 'acme/bill']];
        yield 'chosen requirement goes once' => [['acme/account', 'acme/pay'], ['acme/pay', 'acme/account']];
        yield 'several modules of the kind' => [['acme/print'], 'The module acme/print needs one of the modules: acme/ink, acme/laser'];
        yield 'no module of the kind' => [['acme/void'], 'The module acme/void needs one of the modules: adzercms/absent-implementation'];
        yield 'module outside the offer' => [['acme/ink'], 'This action is not available for the package'];
    }

    public function testTemplateHoldsTheModulesOfItsManifestAndRunsOnThePhpOfTheCore(): void
    {
        $manifest = json_decode((string) file_get_contents(\dirname(__DIR__, 3).'/skeleton/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        $modules = array_filter(array_map(strval(...), array_keys($manifest['require'])), static fn (string $name): bool => Registry::engine($name) && 'adzercms/core' !== $name);

        self::assertSame(NewSite::HELD, array_values($modules));
        self::assertTrue(NewSite::runs(\PHP_MAJOR_VERSION.'.'.\PHP_MINOR_VERSION));
        self::assertFalse(NewSite::runs('7.4'));
    }

    private static function site(): NewSite
    {
        return new NewSite(self::service(Catalog::class));
    }

    private function needs(string $name, string ...$required): void
    {
        $this->packages[$name][0]['require'] = array_fill_keys($required, '*');
    }
}
