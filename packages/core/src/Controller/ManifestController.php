<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Controller;

use AdzerCMS\Core\Http\ImmutableFileResponse;
use AdzerCMS\Core\Setting\Images;
use AdzerCMS\Core\Site\AppIcon;
use AdzerCMS\Core\Site\AppIcons;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\SiteManifest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;

#[AsController]
final readonly class ManifestController
{
    private const TYPE = 'application/manifest+json';

    public function __construct(
        private SiteManifest $manifest,
        private AppIcons $icons,
    ) {
    }

    #[Route('/manifest.webmanifest', name: SiteManifest::ROUTE, defaults: [Hosts::ROLE => Hosts::SITE], methods: ['GET'])]
    public function manifest(Request $request): Response
    {
        return new JsonResponse($this->manifest->members($request), headers: ['Content-Type' => self::TYPE]);
    }

    #[Route('/icon/{icon}.png', name: AppIcons::ROUTE, requirements: ['icon' => new EnumRequirement(AppIcon::class)], defaults: [Hosts::ROLE => Hosts::SHARED], methods: ['GET'])]
    public function icon(AppIcon $icon, Request $request): Response
    {
        $address = $this->icons->address($icon) ?? throw new NotFoundHttpException();
        if ($request->query->getString(Images::VERSION) !== $this->icons->version()) {
            return new RedirectResponse($address);
        }

        return new ImmutableFileResponse($this->icons->path($icon) ?? throw new NotFoundHttpException(), $request);
    }
}
