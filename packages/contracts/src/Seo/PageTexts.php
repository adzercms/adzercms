<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Seo;

interface PageTexts
{
    public function of(Page $page): ?PageText;
}
