<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Translation\Fixture;

use AdzerCMS\Core\Site\Hosts;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsController]
final class PlacesController
{
    public const SHOWN = ['core.event.message', 'core.event.password_reset'];
    public const UNKNOWN = 'fixture.places.unknown';

    #[Route('/fixture/places', name: 'fixture_places', methods: ['GET'])]
    #[Route('/fixture/site/places', name: 'fixture_site_places', defaults: [Hosts::ROLE => Hosts::SITE], methods: ['GET'])]
    public function places(TranslatorInterface $translator): Response
    {
        $texts = array_map(static fn (string $key): string => '<p>'.htmlspecialchars($translator->trans($key)).'</p>', [...self::SHOWN, self::UNKNOWN]);

        return new Response('<!DOCTYPE html><html><body>'.implode('', $texts).'</body></html>');
    }
}
