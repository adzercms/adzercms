<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Controller;

use AdzerCMS\Core\Http\ImmutableFileResponse;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Shop\Photo\ProductPhotos;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PhotoController extends AbstractController
{
    public const ROUTE = 'shop_photo';

    public function __construct(private readonly ProductPhotos $photos)
    {
    }

    #[Route('/shop/photo/{name}', name: self::ROUTE, requirements: ['name' => '[^/]+'], defaults: [Hosts::ROLE => Hosts::SHARED], methods: ['GET'])]
    public function photo(string $name, Request $request): Response
    {
        if ($request->query->get(ProductPhotos::VERSION) !== $this->photos->version()) {
            return $this->redirect($this->photos->url($name));
        }

        return new ImmutableFileResponse($this->photos->path($name) ?? throw $this->createNotFoundException(), $request);
    }
}
