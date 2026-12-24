<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Site\Fixture;

use AdzerCMS\Core\Site\TranslatedRecord;
use AdzerCMS\Core\Site\TranslatedTexts;

final class Sign implements TranslatedRecord
{
    use TranslatedTexts;

    public static function translated(): array
    {
        return ['title' => 6, 'text' => null];
    }

    public function title(): string
    {
        return $this->translation('title') ?? 'Мост';
    }
}
