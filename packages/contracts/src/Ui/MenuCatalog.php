<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

// ACMS-CORE-1406
interface MenuCatalog
{
    /** @return list<MenuItem> */
    public function catalog(Area $area): array;
}
