<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Tests;

use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Mobile\Tests\Fixture\Studio;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

final class SectionsTest extends SchemaTestCase
{
    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function sections(): iterable
    {
        yield 'a section with data goes out under the module key' => [['name' => 'Studio', 'staff' => [['name' => 'Anna']]], '{"sections":{"mobile":{"name":"Studio","staff":[{"name":"Anna"}]}}}'];
        yield 'a section without data stays out' => [[], '{"sections":{}}'];
    }

    /** @param array<string, mixed> $data */
    #[Group('ACMS-MOB-0002')]
    #[Group('ACMS-MOB-0003')]
    #[DataProvider('sections')]
    public function testSectionsGoOutByModuleKeyWithoutEmptyOnes(array $data, string $json): void
    {
        self::service(Studio::class)->data = $data;

        $this->client->request('GET', '/api/mobile');

        self::assertResponseIsSuccessful();
        self::assertSame($json, $this->client->getResponse()->getContent());
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
    }
}
