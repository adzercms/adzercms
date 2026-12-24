<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Module;

use AdzerCMS\Contracts\Module\Module;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class ModuleSkeletonTest extends TestCase
{
    private const DESCRIPTION = 'SMS through a pigeon post';
    private const RUSSIAN = 'SMS голубиной почтой';
    private const TITLE = 'Pigeon SMS';
    private const RUSSIAN_TITLE = 'SMS голубями';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/module-skeleton-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    /** @param list<string> $answers */
    #[Group('ACMS-US-0039')]
    #[Group('ACMS-CORE-0959')]
    #[Group('ACMS-CORE-1297')]
    #[DataProvider('answers')]
    public function testCreatedProjectIsModulePackageOfAuthorAnswers(array $answers, string $namespace, string $bundle, string $key): void
    {
        $composer = (new ExecutableFinder())->find('composer') ?? self::fail('composer is not in PATH');
        $repository = json_encode(['type' => 'path', 'url' => \dirname(__DIR__, 3).'/module-skeleton', 'options' => ['symlink' => false]], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        (new Process([\PHP_BINARY, $composer, 'create-project', 'adzercms/module-skeleton', $this->directory, '--repository='.$repository, '--stability=dev', '--no-install', '--no-scripts', '--no-interaction']))->mustRun();
        (new Process([\PHP_BINARY, 'setup.php'], $this->directory, input: implode("\n", $answers)."\n"))->mustRun();

        $files = array_map(static fn (SplFileInfo $file): string => strtr($file->getRelativePathname(), '\\', '/'), iterator_to_array((new Finder())->files()->ignoreDotFiles(false)->in($this->directory)->sortByName(), false));
        self::assertSame(['.github/workflows/ci.yml', '.gitignore', 'composer.json', "src/{$bundle}.php", "tests/{$key}Test.php"], $files);

        $manifest = json_decode((string) file_get_contents($this->directory.'/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertSame(['name', 'type', 'description', 'license', 'require', 'autoload', 'extra'], array_keys($manifest));
        self::assertSame(
            ['adzercms-module', self::DESCRIPTION, ['psr-4' => [$namespace.'\\' => 'src/']], ['adzercms' => ['bundle' => $namespace.'\\'.$bundle, 'description' => ['ru' => self::RUSSIAN], 'title' => ['en' => self::TITLE, 'ru' => self::RUSSIAN_TITLE]]]],
            [$manifest['type'], $manifest['description'], $manifest['autoload'], $manifest['extra']],
        );

        foreach (["src/{$bundle}.php" => ["namespace {$namespace};", "final class {$bundle} extends Module"], "tests/{$key}Test.php" => ["namespace {$namespace}\\Tests;", "final class {$key}Test", "'{$bundle}'"]] as $file => $fragments) {
            (new Process([\PHP_BINARY, '-l', $file], $this->directory))->mustRun();
            foreach ($fragments as $fragment) {
                self::assertStringContainsString($fragment, (string) file_get_contents($this->directory.'/'.$file));
            }
        }

        file_put_contents($this->directory.'/src/Probe.php', "<?php\n\nnamespace {$namespace};\n\nfinal class Probe\n{\n}\n");
        require $this->directory.'/src/Probe.php';
        require $this->directory."/src/{$bundle}.php";
        $module = new ($namespace.'\\'.$bundle)();
        self::assertInstanceOf(Module::class, $module);
        $container = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => $this->directory]));
        $module->getContainerExtension()?->load([], $container);
        $services = array_filter($container->getDefinitions(), static fn (Definition $definition): bool => !$definition->hasTag('container.excluded'));
        self::assertSame(['service_container', $namespace.'\Probe'], array_keys($services), 'a class of the module is a service without a registration of its own');
    }

    /** @return iterable<string, array{list<string>, string, string, string}> */
    public static function answers(): iterable
    {
        yield 'defaults from the package name' => [['acme/sms-pilot', '', '', self::TITLE, self::RUSSIAN_TITLE, self::DESCRIPTION, self::RUSSIAN], 'Acme\SmsPilot', 'SmsPilotBundle', 'SmsPilot'];
        yield 'own namespace and bundle after a wrong name, an empty title and an empty description' => [['Acme/Pigeon', 'acme/pigeon', 'Acme\Post\Pigeon', 'CarrierBundle', '', self::TITLE, self::RUSSIAN_TITLE, ' ', self::DESCRIPTION, self::RUSSIAN], 'Acme\Post\Pigeon', 'CarrierBundle', 'Carrier'];
    }
}
