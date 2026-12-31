<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Translation;

use AdzerCMS\Core\CoreBundle;
use AdzerCMS\Core\Text\Texts;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\CacheWarmer\TranslationsCacheWarmer;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Translation\Translator;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\Translation\Formatter\MessageFormatter;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\TranslatorBagInterface;

final class EngineCatalogueTest extends TestCase
{
    private const LOCALE = 'en';
    private const MESSAGE = 'core.action.close';
    private const OVERRIDE = 'Shut';
    private const FOREIGN = 'foreign.message';

    #[Group('ACMS-CORE-1106')]
    #[Group('ACMS-CORE-1392')]
    public function testItIsBuiltOfTheEnginePackagesWithTheOverrideOfTheInstance(): void
    {
        $directory = sys_get_temp_dir().'/'.uniqid('acms-catalogue-', true);
        $package = \dirname(__DIR__, 2);
        $files = new Filesystem();
        try {
            $files->dumpFile($foreign = $directory.'/foreign/translations/messages.en.php', \sprintf("<?php return ['%s' => 'Foreign'];", self::FOREIGN));
            $files->dumpFile($override = $directory.'/translations/messages+intl-icu.en.php', \sprintf("<?php return ['%s' => '%s'];", self::MESSAGE, self::OVERRIDE));

            $container = new ContainerBuilder(new ParameterBag([
                'translator.default_path' => $directory.'/translations',
                'kernel.bundles' => ['CoreBundle' => CoreBundle::class, 'FrameworkBundle' => FrameworkBundle::class],
                'kernel.bundles_metadata' => [
                    'CoreBundle' => ['path' => $package, 'namespace' => 'AdzerCMS\\Core'],
                    'FrameworkBundle' => ['path' => $directory.'/foreign', 'namespace' => 'Foreign'],
                ],
            ]));
            $container->register('xliff', XliffFileLoader::class);
            $container->register('php', PhpFileLoader::class);
            $container->register('adzercms.locks', FlockStore::class);
            $container->register('lock.default.factory', LockFactory::class)->setArguments([null]);
            $container->register('translation.warmer', TranslationsCacheWarmer::class)->setArguments([new Reference(ContainerInterface::class)]);
            $container->register('translator.default', Translator::class)->setArguments([
                ServiceLocatorTagPass::register($container, ['xliff' => new Reference('xliff'), 'php' => new Reference('php')]),
                new Definition(MessageFormatter::class),
                self::LOCALE,
                ['xliff' => ['xlf'], 'php' => ['php']],
                ['cache_dir' => $directory.'/build', 'resource_files' => [self::LOCALE => [$foreign, $package.'/translations/messages+intl-icu.en.xlf', $override]]],
                [self::LOCALE],
            ])->addMethodCall('setFallbackLocales', [['ru']]);
            (new CoreBundle())->process($container);
            foreach ([Texts::CATALOGUE, Texts::CATALOGUE.'.warmer'] as $id) {
                $container->getDefinition($id)->setPublic(true);
            }
            $container->compile();

            $warmer = $container->get(Texts::CATALOGUE.'.warmer');
            self::assertInstanceOf(CacheWarmerInterface::class, $warmer);
            $warmer->warmUp($directory);
            self::assertCount(1, glob($directory.'/build/engine/catalogue.en.*.php') ?: [], 'the build holds the catalogue');

            $translator = $container->get(Texts::CATALOGUE);
            self::assertInstanceOf(TranslatorBagInterface::class, $translator);
            $catalogue = $translator->getCatalogue(self::LOCALE);
            self::assertSame(self::OVERRIDE, $catalogue->get(self::MESSAGE));
            self::assertTrue($catalogue->defines('core.action.connect'));
            self::assertFalse($catalogue->has(self::FOREIGN));
            self::assertNull($catalogue->getFallbackCatalogue());
        } finally {
            $files->remove($directory);
        }
    }
}
