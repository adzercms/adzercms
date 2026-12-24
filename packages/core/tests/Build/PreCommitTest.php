<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Build;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class PreCommitTest extends TestCase
{
    private const SCRIPT = __DIR__.'/../../bin/adzercms-pre-commit';
    private const MANIFEST = 'modules/design/composer.json';
    private const MIGRATION = 'modules/design/migrations/Version20260101000000.php';

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/adzercms-pre-commit-'.bin2hex(random_bytes(4));
        $files = new Filesystem();
        $files->dumpFile($this->root.'/composer.json', json_encode([
            'repositories' => [['type' => 'path', 'url' => 'modules/*', 'options' => ['symlink' => true]], ['packagist.org' => false]],
            'require' => ['acme/design' => '*'],
            'minimum-stability' => 'dev',
        ], \JSON_THROW_ON_ERROR));
        $files->dumpFile($this->root.'/'.self::MANIFEST, '{"name": "acme/design"}');
        $files->symlink(__DIR__.'/Fixture/php', $this->root.'/bin/php');
        $this->git('init', '--quiet');
        $this->lock();
        $this->git('add', '.');
        $this->commit();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    #[Group('ACMS-CORE-1037')]
    #[DataProvider('locks')]
    public function testManifestOfAPathPackageCommitsWithTheLockCarryingIt(bool $locked, bool $passes): void
    {
        (new Filesystem())->dumpFile($this->root.'/'.self::MANIFEST, '{"name": "acme/design", "description": "Design"}');
        if ($locked) {
            $this->lock();
            $this->git('add', 'composer.lock');
            $this->commit();
        }
        $this->git('add', self::MANIFEST);

        $this->assertGate($passes, self::MANIFEST);
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function locks(): iterable
    {
        yield 'the lock carries the staged manifest' => [true, true];
        yield 'the lock lags behind the staged manifest' => [false, false];
    }

    #[Group('ACMS-CORE-1104')]
    #[DataProvider('migrations')]
    public function testMigrationChangesOnlyTheTablesOfItsModule(bool $neighbour, string $table, string $named, bool $passes): void
    {
        $this->migration("\$this->addSql('UPDATE {$table} SET name = name');");
        if ($neighbour) {
            (new Filesystem())->dumpFile($this->root.'/modules/catalog/src/Entity/Product.php', "<?php\n\n#[ORM\\Table(name: 'products')]\nfinal class Product\n{\n}\n");
            $this->git('add', 'modules/catalog');
        }
        $this->git('add', self::MIGRATION);

        $this->assertGate($passes, self::MIGRATION, ['ADZERCMS_MIGRATION_HANDOVER' => $named]);
    }

    /** @return iterable<string, array{bool, string, string, bool}> */
    public static function migrations(): iterable
    {
        yield 'a table of another module' => [true, 'products', '', false];
        yield 'a table handed over by a file the commit names' => [true, 'products', self::MIGRATION, true];
        yield 'a table of its own beside another module' => [true, 'banners', '', true];
        yield 'a tree without entities of other modules' => [false, 'banners', '', true];
    }

    #[Group('ACMS-CORE-0932')]
    #[DataProvider('edits')]
    public function testCommittedMigrationChangesBeyondCommentsOnlyNamedByTheCommit(string $statement, string $named, bool $passes): void
    {
        $this->migration("\$this->addSql('UPDATE banners SET name = name');");
        $this->git('add', self::MIGRATION);
        $this->commit();
        $this->migration($statement);
        $this->git('add', self::MIGRATION);

        $this->assertGate($passes, self::MIGRATION, ['ADZERCMS_MIGRATION_EDIT' => $named]);
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function edits(): iterable
    {
        yield 'a comment' => ["// banners keep their names\n        \$this->addSql('UPDATE banners SET name = name');", '', true];
        yield 'the code' => ["\$this->addSql('UPDATE banners SET name = title');", '', false];
        yield 'the code of a file the commit names' => ["\$this->addSql('UPDATE banners SET name = title');", 'modules/catalog/migrations/Version20260101000001.php '.self::MIGRATION, true];
    }

    #[Group('ACMS-CORE-1334')]
    #[DataProvider('bundles')]
    public function testMigrationMovesToTheSetWhoseBundleNamesTheFormerOne(string $former, bool $passes): void
    {
        $this->migration("\$this->addSql('UPDATE banners SET name = name');");
        $this->git('add', self::MIGRATION);
        $this->commit();
        $moved = 'modules/layout/migrations/'.basename(self::MIGRATION);
        $files = new Filesystem();
        $files->dumpFile($this->root.'/'.$moved, str_replace('Acme\Design', 'Acme\Layout', $files->readFile($this->root.'/'.self::MIGRATION)));
        $files->dumpFile($this->root.'/modules/layout/src/LayoutBundle.php', "<?php\n\nnamespace Acme\\Layout;\n\nfinal class LayoutBundle\n{\n    public static function formerMigrations(): array\n    {\n        return [{$former}];\n    }\n}\n");
        $this->git('rm', '--quiet', self::MIGRATION);
        $this->git('add', 'modules/layout');

        $this->assertGate($passes, $moved);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function bundles(): iterable
    {
        yield 'the bundle names the former set' => ["'Acme\\Design\\Migrations'", true];
        yield 'the bundle does not name it' => ['', false];
    }

    #[Group('ACMS-CORE-0014')]
    #[Group('ACMS-CORE-0031')]
    #[Group('ACMS-CORE-0156')]
    #[DataProvider('statements')]
    public function testSourceKeepsToItsRules(string $statement, bool $passes): void
    {
        $this->migration($statement);
        $this->git('add', self::MIGRATION);

        $this->assertGate($passes, self::MIGRATION);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function statements(): iterable
    {
        yield 'a schema change by the platform' => ["\$this->addSql(\$this->platform->getDropTableSQL('banners'));", true];
        yield 'a schema change by a string' => ["\$this->addSql('drop table banners');", false];
        yield 'an application class' => ["\$this->addSql('UPDATE banners SET kind = ?', [\\Acme\\Design\\Kind::Wide->value]);", false];
        yield 'a native moment' => ["\$this->addSql('UPDATE banners SET at = ?', [new \\DateTimeImmutable()]);", false];
    }

    #[Group('ACMS-TEST-0184')]
    #[DataProvider('scripts')]
    public function testScriptOfThePagesCommitsOnlyWhenItParses(string $script, bool $passes): void
    {
        self::assertNotNull((new ExecutableFinder())->find('node'), 'node is not in PATH');
        (new Filesystem())->dumpFile($this->root.'/modules/design/public/banner.js', $script);
        $this->git('add', 'modules/design/public');

        $this->assertGate($passes, 'modules/design/public/banner.js');
    }

    /** @return iterable<string, array{string, bool}> */
    public static function scripts(): iterable
    {
        yield 'a module' => ["import {wide} from 'acme/kinds';\n\nexport const kind = await wide;\n", true];
        yield 'a name declared twice' => ["let kind = null;\nlet kind = 'wide';\n", false];
    }

    #[Group('ACMS-TEST-0180')]
    public function testPackageIsCheckedAsTheCommitHasIt(): void
    {
        $files = new Filesystem();
        $files->dumpFile($this->root.'/modules/design/src/Banner.php', "<?php\n\nfinal class Banner\n{\n}\n");
        $this->git('add', 'modules/design/src');
        $files->dumpFile($this->root.'/modules/design/src/Unfinished.php', "<?php\n");

        (new Process(['sh', self::SCRIPT], $this->root))->run();

        self::assertEqualsCanonicalizing(['./composer.json', './src/Banner.php'], array_values((array) preg_grep('#^\./#', explode("\n", $files->readFile($this->root.'/calls')))), 'a file outside the commit does not get into the check');
    }

    private function migration(string $statement): void
    {
        $files = new Filesystem();
        $files->dumpFile($this->root.'/'.self::MIGRATION, "<?php\n\nnamespace Acme\\Design\\Migrations;\n\nuse Doctrine\\DBAL\\Schema\\Schema;\nuse Doctrine\\Migrations\\AbstractMigration;\n\n"
            ."final class Version20260101000000 extends AbstractMigration\n{\n    public function up(Schema \$schema): void\n    {\n        {$statement}\n    }\n}\n");
        $files->symlink(__DIR__.'/Fixture/php', $this->root.'/vendor/bin/php-cs-fixer');
    }

    /** @param array<string, string> $environment */
    private function assertGate(bool $passes, string $refused, array $environment = []): void
    {
        $gate = new Process(['sh', self::SCRIPT], $this->root, ['PHP_BINARY' => \PHP_BINARY, ...$environment]);
        $gate->run();

        self::assertSame([$passes, !$passes], [$gate->isSuccessful(), str_contains($gate->getOutput(), $refused)], $gate->getOutput());
    }

    private function lock(): void
    {
        (new Process(['composer', 'update', '--no-install', '--no-interaction', '--quiet'], $this->root, ['COMPOSER_HOME' => $this->root.'/var/composer']))->mustRun();
    }

    private function commit(): void
    {
        $this->git('-c', 'user.name=test', '-c', 'user.email=test@example.com', 'commit', '--quiet', '-m', 'state');
    }

    private function git(string ...$arguments): void
    {
        (new Process(['git', ...$arguments], $this->root))->mustRun();
    }
}
