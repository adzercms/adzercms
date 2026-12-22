<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Translation;

use AdzerCMS\Core\Text\EditedTexts;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Translation\Translator as CachedTranslator;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\Formatter\MessageFormatter;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Cache\CacheInterface;

final class EditedTextsTest extends TestCase
{
    private const LOCALES = ['en', 'ru'];
    private const MESSAGE = 'core.setting.language';
    private const TEXT = 'Edited text';

    #[Group('ACMS-CORE-1062')]
    public function testTextsWithoutDatabaseAddressAreEmptyWithoutConnection(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('createQuery');

        self::assertSame([], (new EditedTexts($em, '', new Translator('ru'), ['ru'], new ArrayAdapter()))->of('ru'));
    }

    #[Group('ACMS-CORE-0995')]
    public function testEditStaysWhenTheCatalogueOfAnotherLanguageIsBuiltAfterIt(): void
    {
        $directory = sys_get_temp_dir().'/'.uniqid('acms-texts-', true);
        try {
            self::translator($directory)->getCatalogue(self::LOCALES[0]);
            $translator = self::translator($directory);
            $snapshot = $this->createStub(CacheInterface::class);
            $snapshot->method('get')->willReturn([self::LOCALES[0] => ['messages' => [self::MESSAGE => self::TEXT]]]);

            (new EditedTexts($this->createStub(EntityManagerInterface::class), 'sqlite://', $translator, self::LOCALES, $snapshot))->apply();

            self::assertSame(self::TEXT, $translator->trans(self::MESSAGE, locale: self::LOCALES[0]));
        } finally {
            (new Filesystem())->remove($directory);
        }
    }

    private static function translator(string $directory): CachedTranslator
    {
        $loaders = new Container();
        $loaders->set('loader', new XliffFileLoader());

        return new CachedTranslator($loaders, new MessageFormatter(), self::LOCALES[0], ['loader' => ['xlf']], [
            'cache_dir' => $directory,
            'resource_files' => array_combine(self::LOCALES, array_map(static fn (string $locale): array => [\dirname(__DIR__, 2)."/translations/messages+intl-icu.$locale.xlf"], self::LOCALES)),
        ], self::LOCALES);
    }
}
