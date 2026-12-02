<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use Opotopo\SellerApi\SellerApiClient;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

// ACMS-OTO-0010
#[AutoconfigureTag]
interface Synced
{
    public function synced(SellerApiClient $client): void;
}
