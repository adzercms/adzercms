<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests;

trait SplitHosts
{
    private const SITE = 'http://site.localhost';
    protected const CABINET = 'http://localhost';
    protected const ALIAS = 'http://alias.localhost';
    protected const ZONE = 'http://en.localhost';
    private const HOSTS = [
        'SITE_URI' => self::SITE,
        'SITE_ZONES' => 'en='.self::ZONE,
        'SYMFONY_TRUSTED_HOSTS' => '^former\.localhost$, ^alias\.localhost$',
    ];

    protected function setUp(): void
    {
        foreach (self::HOSTS as $name => $value) {
            $_SERVER[$name] = $_ENV[$name] = $value;
        }
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach (array_keys(self::HOSTS) as $name) {
            unset($_SERVER[$name], $_ENV[$name]);
        }
    }
}
