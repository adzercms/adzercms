<?php

declare(strict_types=1);

namespace AdzerCMS\Realtime\Tests;

use AdzerCMS\Realtime\Channels;
use AdzerCMS\Realtime\Hub;
use AdzerCMS\Realtime\LiveChanges;
use AdzerCMS\Realtime\LiveEntities;
use AdzerCMS\Realtime\Tests\Fixture\HeraldHub;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\After;

trait Heralded
{
    private HeraldHub $herald;

    private LiveChanges $changes;

    private function herald(LiveEntities ...$sources): void
    {
        $this->herald = new HeraldHub();
        $this->changes = new LiveChanges(new Hub([$this->herald]), new Channels('http://localhost'), $sources);
        $this->em->getEventManager()->addEventListener([Events::onFlush, Events::postFlush], $this->changes);
    }

    #[After]
    protected function unherald(): void
    {
        if (isset($this->changes)) {
            $this->em->getEventManager()->removeEventListener([Events::onFlush, Events::postFlush], $this->changes);
        }
    }

    /**
     * @phpstan-impure
     *
     * @return list<list<string>>
     */
    private function released(): array
    {
        $this->changes->release();

        return $this->herald->released();
    }
}
