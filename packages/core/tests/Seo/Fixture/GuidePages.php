<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Seo\Fixture;

use AdzerCMS\Contracts\Seo\Page;
use AdzerCMS\Contracts\Seo\Pages;
use AdzerCMS\Contracts\Seo\PageSet;
use AdzerCMS\Core\Entity\Text;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class GuidePages implements Pages
{
    public function pages(): array
    {
        $tales = new Page('fixture_shelf', new TranslatableMessage('fixture.shelf'), parameters: ['name' => 'tales']);

        return [
            new Page('fixture_guide', new TranslatableMessage('fixture.guide'), ['fixture_guide_part', 'fixture_guide_file'], [Text::class]),
            new PageSet('fixture_shelf', static fn (): array => [$tales], static fn (array $parameters): ?Page => 'tales' === ($parameters['name'] ?? null) ? $tales : null, ['fixture_shelf_file']),
        ];
    }
}
