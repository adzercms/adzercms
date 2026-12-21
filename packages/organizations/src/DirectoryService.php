<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Module\Switchable;
use AdzerCMS\Organizations\Entity\Requisites;

interface DirectoryService extends Switchable
{
    public function party(Credentials $credentials, string $inn): ?Requisites;

    public function bank(Credentials $credentials, string $bik): ?Requisites;
}
