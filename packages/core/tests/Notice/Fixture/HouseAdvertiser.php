<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Notice\Fixture;

use AdzerCMS\Contracts\Notice\Advertiser;
use Symfony\Component\Translation\StaticMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

final class HouseAdvertiser implements Advertiser
{
    public ?string $subject = null;

    public function advertises(): ?TranslatableInterface
    {
        return null === $this->subject ? null : new StaticMessage($this->subject);
    }
}
