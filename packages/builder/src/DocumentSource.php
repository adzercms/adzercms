<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;

#[AutoconfigureTag]
interface DocumentSource
{
    public function document(Request $request): ?Document;
}
