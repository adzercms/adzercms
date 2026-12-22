<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Analytics;

use AdzerCMS\Contracts\Analytics\Counter;
use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Ui\ContentSource;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Security\KeyedAddress;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;

final readonly class Counters implements ContentSource
{
    public function __construct(
        private Switches $switches,
        private Security $security,
        private RequestStack $requests,
    ) {
    }

    /** @return list<array{Counter, Credentials}> */
    public function active(): array
    {
        $request = $this->requests->getMainRequest();

        return $this->counted() && (null === $request || !KeyedAddress::matches($request))
            ? array_values($this->switches->enabled(Counter::class))
            : [];
    }

    public function counted(): bool
    {
        return !$this->security->isGranted(Role::ADMIN) && !$this->security->isGranted(AuthenticatedVoter::IS_IMPERSONATOR);
    }

    public function sources(Request $request): array
    {
        $sources = [];
        foreach ($this->active() as [$counter]) {
            foreach ($counter->origins() as $directive => $origins) {
                $sources[$directive] = [...$sources[$directive] ?? [], ...$origins];
            }
        }

        return $sources;
    }
}
