<?php

declare(strict_types=1);

namespace AdzerCMS\Core;

use AdzerCMS\Contracts\Account\Identifier;
use AdzerCMS\Contracts\Account\UserCreation;
use AdzerCMS\Contracts\Account\UserPlaces;
use AdzerCMS\Contracts\Analytics\Traffic;
use AdzerCMS\Contracts\Login\LoginListener;
use AdzerCMS\Contracts\Login\ProfileReceiver;
use AdzerCMS\Contracts\Login\ProfileSender;
use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Contracts\Module\ModuleManagement;
use AdzerCMS\Contracts\Module\Switchable;
use AdzerCMS\Contracts\Notice\Advertiser;
use AdzerCMS\Contracts\Notice\BotListener;
use AdzerCMS\Contracts\Seo\Pages;
use AdzerCMS\Contracts\Seo\PageTexts;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Rule;
use AdzerCMS\Contracts\Text\ValueSection;
use AdzerCMS\Contracts\Ui\Columns;
use AdzerCMS\Contracts\Ui\ContentSource;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Contracts\Ui\Landing;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuCatalog;
use AdzerCMS\Contracts\Ui\PageEditor;
use AdzerCMS\Contracts\Ui\Palette;
use AdzerCMS\Contracts\Ui\RecordMenu;
use AdzerCMS\Contracts\Ui\SiteMenu;
use AdzerCMS\Contracts\Ui\SiteSections;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Account\Password;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Asset\LibraryResolver;
use AdzerCMS\Core\Asset\LibraryStorage;
use AdzerCMS\Core\Asset\ModuleImportMap;
use AdzerCMS\Core\Confirmation\Confirmations;
use AdzerCMS\Core\Journal\ActType;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Notice\Channel;
use AdzerCMS\Core\Notice\MailTransport;
use AdzerCMS\Core\Schedule\Schedule;
use AdzerCMS\Core\Schema\MigrationMarks;
use AdzerCMS\Core\Schema\MigrationOrder;
use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Security\LoginTarget;
use AdzerCMS\Core\Security\RecordProvider;
use AdzerCMS\Core\Security\UserChecker;
use AdzerCMS\Core\Security\UserProvider;
use AdzerCMS\Core\Security\ZoneArrival;
use AdzerCMS\Core\Session\FileSessions;
use AdzerCMS\Core\Session\Logins;
use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Site\Home;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\SiteMatcher;
use AdzerCMS\Core\Site\SiteUrls;
use AdzerCMS\Core\Site\TrustedHosts;
use AdzerCMS\Core\Text\Texts;
use AdzerCMS\Core\Timing\TimedTemplates;
use AdzerCMS\Core\Timing\Timings;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\OwnersPass;
use AdzerCMS\Core\Ui\PublicForm;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\Migrations\Metadata\Storage\MetadataStorage;
use Doctrine\Migrations\Version\Comparator;
use Facile\DoctrineMySQLComeBack\Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\RetryableHttpClient;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CoreBundle extends AbstractBundle implements CompilerPassInterface
{
    public const LOCK_DIRECTORY = 'adzercms.lock_dir';
    public const SCHEDULE_DIRECTORY = 'adzercms.schedule_dir';
    private const RECONNECT_ATTEMPTS = 1;
    private const TEST_HASHER = ['algorithm' => 'auto', 'cost' => 4, 'time_cost' => 3, 'memory_cost' => 10];
    private const SESSION_GC_PROBABILITY = 1;
    private const FALLBACK_LOCALE = 'en';
    private const LOCALES = [self::FALLBACK_LOCALE, 'ru'];
    private const TEST_MAILER = 'null://null';
    private const LOCKS = 'adzercms.locks';
    private const LOCK_DIR = '%kernel.project_dir%/var/lock/%kernel.environment%';
    private const SCHEDULE_DIR = '%kernel.project_dir%/var/schedule/%kernel.environment%';
    private const LOCK_KIND = 'flock';
    private const LOCK_FACTORY = 'lock.default.factory';
    private const SYSTEM_CACHE = 'adzercms.cache.system';
    private const CACHE_SEED = 'adzercms';
    private const TEMPLATES = 'twig';
    private const TEMPLATE_CACHE = 'twig.template_cache.chain';
    private const TEMPLATE_CACHE_BUILT = 'twig.template_cache.readonly_cache';
    private const TRANSLATOR = 'adzercms.translator';
    private const TRANSLATOR_DEFAULT = 'translator.default';
    private const TRANSLATOR_WARMER = 'translation.warmer';
    private const ENGINE_CATALOGS = '/engine';
    private const IMPORTMAP_READER = 'asset_mapper.importmap.config_reader';
    private const IMPORTMAPS = 'adzercms.importmaps';
    private const IMPORTMAP_FILES = 'adzercms.importmap_files';
    private const IMPORTMAP_STORAGE = 'asset_mapper.importmap.remote_package_storage';
    private const IMPORTMAP_RESOLVER = 'asset_mapper.importmap.resolver';
    private const IMPORTMAP_VENDOR = 'assets/vendor';
    private const IMPORTMAP_HTTP = 'asset_mapper.http_client';
    private const HTTP_MOCK = 'http_client.mock_client';
    private const HTTP_CLIENT = 'http_client';
    private const MIGRATION_MARKS = 'adzercms.migration_marks';
    private const MIGRATION_RECEIVERS = 'adzercms.migration_receivers';
    private const ROUTER = 'router.default';
    private const REQUEST_CONTEXT = 'router.request_context';
    private const ERROR_TEMPLATES = '/templates/twig';
    private const SITE_TEMPLATES = '/templates/site';
    private const DESIGN_OVERRIDES = '/templates/bundles/*Bundle';
    private const BUNDLE_SUFFIX = 'Bundle';

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $mappings = [];
        $migrations = [];
        $receivers = [];
        $templates = [];
        $site = [];
        $overrides = [];
        $importmaps = [];
        $files = [];
        foreach (self::engineBundles($builder) as $name => ['class' => $class, 'path' => $path, 'namespace' => $namespace]) {
            if (is_dir($path.'/src/Entity')) {
                $mappings[$name] = ['type' => 'attribute', 'is_bundle' => false, 'dir' => $path.'/src/Entity', 'prefix' => $namespace.'\\Entity'];
            }
            if ($builder->fileExists($path.'/importmap.php')) {
                $importmaps[$name] = $path.'/importmap.php';
            }
            if ($builder->fileExists($path.'/importmap-files.php')) {
                foreach (require $path.'/importmap-files.php' as $library => $paths) {
                    $files[$library] = array_values(array_unique([...$files[$library] ?? [], ...$paths]));
                }
            }
            if (is_dir($path.Registry::MIGRATIONS)) {
                $migrations[$namespace.'\\Migrations'] = $path.Registry::MIGRATIONS;
                foreach (is_subclass_of($class, Module::class) ? $class::formerMigrations() : [] as $former) {
                    $receivers[$former][] = $namespace.'\\Migrations';
                }
            }
            $kind = is_subclass_of($class, Module::class) ? $class::kind() : null;
            if (null !== $kind && $kind->single() && ucfirst($kind->key()).self::BUNDLE_SUFFIX !== $name && is_dir($path.'/templates')) {
                $templates[$path.'/templates'] = ucfirst($kind->key());
            }
            if (CoreKind::Theme === $kind && is_dir($path.self::SITE_TEMPLATES)) {
                $site[$path.self::SITE_TEMPLATES] = ucfirst(CoreKind::Design->key());
            }
            if (CoreKind::Design === $kind) {
                foreach (glob($path.self::DESIGN_OVERRIDES, \GLOB_ONLYDIR) ?: [] as $override) {
                    $overrides[$override] = substr(basename($override), 0, -\strlen(self::BUNDLE_SUFFIX));
                }
            }
        }
        $templates = $overrides + $templates + $site;
        $templates[$this->getPath().self::ERROR_TEMPLATES] = 'Twig';

        $builder->prependExtensionConfig('doctrine', [
            'dbal' => [
                'wrapper_class' => Connection::class,
                'options' => ['x_reconnect_attempts' => self::RECONNECT_ATTEMPTS],
                'types' => [ActType::NAME => ActType::class],
            ],
            'orm' => [
                'naming_strategy' => 'doctrine.orm.naming_strategy.underscore',
                'identity_generation_preferences' => [PostgreSQLPlatform::class => 'identity'],
                'mappings' => $mappings,
            ],
        ]);

        $builder->prependExtensionConfig('doctrine_migrations', [
            'migrations_paths' => $migrations,
            'custom_template' => $this->getPath().'/config/migration.tpl',
            'services' => [Comparator::class => MigrationOrder::class],
            'factories' => [MetadataStorage::class => self::MIGRATION_MARKS],
        ]);

        $test = array_any($builder->getExtensionConfig('framework'), static fn (array $config): bool => true === ($config['test'] ?? null));

        $builder->setParameter(self::MIGRATION_RECEIVERS, $receivers);
        $builder->setParameter(self::IMPORTMAPS, $importmaps);
        $builder->setParameter(self::IMPORTMAP_FILES, $files);
        $builder->setParameter('adzercms.files_default', '%kernel.project_dir%/var/files/%kernel.environment%');
        $builder->setParameter('adzercms.files_dir', '%env(default:adzercms.files_default:FILES_DIR)%');
        $builder->setParameter('adzercms.session_files', FileSessions::SCHEME.'%adzercms.files_dir%/sessions');
        $builder->prependExtensionConfig('framework', [
            'trusted_hosts' => TrustedHosts::PATTERN,
            'csrf_protection' => ['stateless_token_ids' => [CsrfGuard::TOKEN_ID, CsrfGuard::LOGIN_ID]],
            'session' => [
                'handler_id' => FileSessions::HANDLER,
                'cookie_lifetime' => Logins::LIFETIME,
                'gc_maxlifetime' => Logins::LIFETIME,
                'metadata_update_threshold' => Logins::LIFETIME,
                'gc_probability' => self::SESSION_GC_PROBABILITY,
            ] + ($test ? ['storage_factory_id' => 'session.storage.factory.mock_file'] : []),
            'enabled_locales' => self::LOCALES,
            'translator' => ['fallbacks' => [self::FALLBACK_LOCALE], 'cache_dir' => '%kernel.build_dir%/translations'],
            'cache' => ['system' => self::SYSTEM_CACHE, 'prefix_seed' => self::CACHE_SEED],
            'mailer' => ['dsn' => $test ? self::TEST_MAILER : MailTransport::DSN],
            'asset_mapper' => ['paths' => [self::IMPORTMAP_VENDOR => 'vendor'], 'public_prefix' => '%'.Kernel::ASSETS.'%', 'missing_import_mode' => 'strict', 'importmap_polyfill' => false],
            'lock' => self::LOCK_KIND,
            'rate_limiter' => array_map(
                static fn (int $limit): array => ['policy' => 'fixed_window', 'limit' => $limit, 'interval' => PublicForm::INTERVAL],
                [PublicForm::LIMITER => PublicForm::LIMIT, PublicForm::SERIES_LIMITER => PublicForm::SERIES_LIMIT],
            ),
        ]);

        $builder->prependExtensionConfig('twig', ['globals' => ['brand' => '@'.Brand::class, 'password_min' => Password::MIN_LENGTH], 'paths' => $templates]);

        $hasher = $test ? self::TEST_HASHER : 'auto';
        $builder->prependExtensionConfig('security', [
            'password_hashers' => [PasswordAuthenticatedUserInterface::class => $hasher, Confirmations::HASHER => $hasher],
            'providers' => ['users' => ['id' => UserProvider::class], 'records' => ['id' => RecordProvider::class]],
            'role_hierarchy' => [Role::Admin->security() => [Role::User->security(), 'ROLE_ALLOWED_TO_SWITCH']],
            'firewalls' => [LoginTarget::FIREWALL => [
                'lazy' => true,
                'provider' => 'users',
                'user_checker' => UserChecker::class,
                'form_login' => ['login_path' => 'login', 'check_path' => 'login', 'enable_csrf' => true, 'success_handler' => LoginTarget::class],
                'login_link' => [
                    'check_route' => ZoneArrival::ROUTE,
                    'signature_properties' => ['password'],
                    'lifetime' => ZoneArrival::LIFETIME,
                    'max_uses' => 1,
                    'provider' => 'records',
                    'success_handler' => ZoneArrival::class,
                    'failure_handler' => ZoneArrival::class,
                ],
                'logout' => ['path' => '/logout'],
                'switch_user' => ['provider' => 'records'],
            ]],
        ]);
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()->set('env(GEOIP_CITY_DB)', '');
        $container->import('../config/services.php');
        $builder->setAlias(self::TRANSLATOR, 'translator')->setPublic(true);
        $container->parameters()->set(self::LOCK_DIRECTORY, self::LOCK_DIR);
        $container->parameters()->set(self::SCHEDULE_DIRECTORY, self::SCHEDULE_DIR);
        $builder->register(self::LOCKS, FlockStore::class)->setArguments(['%'.self::LOCK_DIRECTORY.'%']);
        $builder->setDefinition(self::SYSTEM_CACHE, new ChildDefinition('cache.adapter.filesystem'))
            ->setAbstract(true)
            ->replaceArgument(2, '%kernel.cache_dir%/pools/system')
            ->addTag('cache.pool', ['clearer' => 'cache.system_clearer', 'reset' => 'reset']);
        $builder->register(self::MIGRATION_MARKS, \Closure::class)
            ->setFactory([MigrationMarks::class, 'factory'])
            ->setArguments(['%'.self::MIGRATION_RECEIVERS.'%']);
        foreach ([Owner::class, Rule::class, Guided::class, Identifier::class, UserPlaces::class, UserCreation::class, Traffic::class, Switchable::class, ModuleManagement::class, ContentSource::class, Fragment::class, Landing::class, Menu::class, MenuCatalog::class, SiteSections::class, SiteMenu::class, PageEditor::class, Tabs::class, Columns::class, RecordMenu::class, Palette::class, BotListener::class, Advertiser::class, LoginListener::class, ProfileSender::class, ProfileReceiver::class, Channel::class, Pages::class, PageTexts::class, ValueSection::class] as $contract) {
            $builder->registerForAutoconfiguration($contract)->addTag($contract);
        }
        Schedule::declare($builder);
    }

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass($this);
        $container->addCompilerPass(new OwnersPass());
    }

    public function process(ContainerBuilder $container): void
    {
        self::texts($container);
        Schedule::collect($container);
        $container->getDefinition(self::LOCK_FACTORY)->replaceArgument(0, new Reference(self::LOCKS));
        if ($container->hasDefinition(self::TEMPLATES)) {
            $container->getDefinition(self::TEMPLATES)->setClass(TimedTemplates::class)->addArgument(new Reference(Timings::class));
        }
        if ($container->hasDefinition(self::TEMPLATE_CACHE)) {
            $container->getDefinition(self::TEMPLATE_CACHE)->replaceArgument(0, [new Reference(self::TEMPLATE_CACHE_BUILT)]);
        }

        if ($container->hasDefinition(self::ROUTER)) {
            $router = $container->getDefinition(self::ROUTER);
            $router->replaceArgument(2, ['generator_class' => SiteUrls::class, 'matcher_class' => SiteMatcher::class] + $router->getArgument(2));
            $container->getDefinition(self::REQUEST_CONTEXT)
                ->addMethodCall('setParameter', [Hosts::PARAMETER, new Reference(Hosts::class)])
                ->addMethodCall('setParameter', [Home::PARAMETER, new Reference(Home::class)]);
        }

        if (!$container->hasDefinition(self::IMPORTMAP_READER)) {
            return;
        }

        $reader = $container->getDefinition(self::IMPORTMAP_READER);
        $container->register(ModuleImportMap::class, ModuleImportMap::class)
            ->setDecoratedService(self::IMPORTMAP_READER)
            ->setArguments([$reader->getArgument(0), $reader->getArgument(1), '%'.self::IMPORTMAPS.'%']);
        $container->getDefinition(self::IMPORTMAP_STORAGE)->setClass(LibraryStorage::class)->addArgument('%'.self::IMPORTMAP_FILES.'%');
        $container->register(LibraryResolver::class, LibraryResolver::class)
            ->setDecoratedService(self::IMPORTMAP_RESOLVER)
            ->setArguments([new Reference('.inner'), new Reference(self::IMPORTMAP_HTTP), '%'.self::IMPORTMAP_FILES.'%']);

        $client = $container->hasDefinition(self::HTTP_MOCK)
            ? (new Definition(HttpClientInterface::class))->setFactory([HttpClient::class, 'create'])
            : new Reference(self::HTTP_CLIENT);
        $container->register(self::IMPORTMAP_HTTP, RetryableHttpClient::class)->setArguments([$client]);
    }

    public function boot(): void
    {
        $translator = $this->container?->get(self::TRANSLATOR, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        if ($translator instanceof TranslatorInterface) {
            Column::translateWith($translator);
        }
    }

    public static function engine(string $bundle): bool
    {
        return self::class === $bundle || is_subclass_of($bundle, Module::class);
    }

    private static function texts(ContainerBuilder $container): void
    {
        $roots = [...array_column(self::engineBundles($container), 'path'), $container->getParameterBag()->resolveValue('%translator.default_path%')];
        $options = $container->getDefinition(self::TRANSLATOR_DEFAULT)->getArgument(4);
        $options['cache_dir'] .= self::ENGINE_CATALOGS;
        $options['resource_files'] = array_filter(array_map(
            static fn (array $paths): array => array_values(array_filter($paths, static fn (string $path): bool => array_any($roots, static fn (string $root): bool => str_starts_with($path, $root.'/')))),
            $options['resource_files'],
        ));

        // ACMS-CORE-1392
        $container->setDefinition(Texts::CATALOGUE, new ChildDefinition(self::TRANSLATOR_DEFAULT))
            ->replaceArgument(4, $options)
            ->addMethodCall('setFallbackLocales', [[]]);
        $container->setDefinition(Texts::CATALOGUE.'.warmer', new ChildDefinition(self::TRANSLATOR_WARMER))
            ->addTag('container.service_subscriber', ['key' => 'translator', 'id' => Texts::CATALOGUE])
            ->addTag('kernel.cache_warmer');
    }

    /** @return array<string, array{class: class-string, path: string, namespace: string}> */
    private static function engineBundles(ContainerBuilder $builder): array
    {
        /** @var array<string, class-string> $classes */
        $classes = $builder->getParameter('kernel.bundles');
        /** @var array<string, array{path: string, namespace: string}> $metadata */
        $metadata = $builder->getParameter('kernel.bundles_metadata');

        $engine = [];
        foreach ($metadata as $name => $bundle) {
            if (self::engine($classes[$name])) {
                $engine[$name] = ['class' => $classes[$name]] + $bundle;
            }
        }

        return $engine;
    }
}
