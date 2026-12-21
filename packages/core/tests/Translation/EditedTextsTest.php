<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Translation;

use AdzerCMS\Core\Text\EditedTexts;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Translation\Translator;

final class EditedTextsTest extends TestCase
{
    #[Group('ACMS-CORE-1062')]
    public function testTextsWithoutDatabaseAddressAreEmptyWithoutConnection(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('createQuery');

        self::assertSame([], (new EditedTexts($em, '', new Translator('ru'), ['ru'], new ArrayAdapter()))->of('ru'));
    }
}
