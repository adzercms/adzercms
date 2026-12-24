<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Controller;

use AdzerCMS\Core\Security\KeyedAddress;
use AdzerCMS\Core\Security\ZoneArrival;
use AdzerCMS\Core\Site\ZoneLinks;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class ZoneController
{
    public function __construct(private ZoneLinks $links)
    {
    }

    #[Route('/zone', name: ZoneLinks::ROUTE, methods: ['GET'])]
    public function leave(Request $request): RedirectResponse
    {
        return new RedirectResponse($this->links->follow($request->query->getString(ZoneArrival::TARGET)) ?? throw new NotFoundHttpException());
    }

    #[Route('/zone/enter', name: ZoneArrival::ROUTE, defaults: [KeyedAddress::ROUTE => true], methods: ['GET'])]
    public function enter(): never
    {
        throw new \LogicException('the key of a zone is handled by the firewall');
    }
}
