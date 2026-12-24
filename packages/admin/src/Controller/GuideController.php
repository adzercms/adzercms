<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Admin\ModuleGuides;
use AdzerCMS\Core\Account\Role;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/guides/{key}')]
#[IsGranted(Role::ADMIN)]
final class GuideController extends AbstractController
{
    public const string PAGE = 'admin_module_guide';
    public const string IMAGE = 'admin_module_guide_image';

    public function __construct(private readonly ModuleGuides $guides)
    {
    }

    #[Route('/{page}', name: self::PAGE, requirements: ['page' => ModuleGuides::PAGE], methods: ['GET'])]
    public function page(string $key, Request $request, string $page = ModuleGuides::START): Response
    {
        return $this->render('@Admin/admin/guide.html.twig', ['guide' => $this->guides->page($key, $page, $request->getLocale()) ?? throw $this->createNotFoundException()]);
    }

    #[Route('/images/{name}', name: self::IMAGE, requirements: ['name' => ModuleGuides::IMAGE], methods: ['GET'])]
    public function image(string $key, string $name, Request $request): Response
    {
        $response = new BinaryFileResponse($this->guides->image($key, $name) ?? throw $this->createNotFoundException(), public: false, autoEtag: true);
        $response->isNotModified($request);

        return $response;
    }
}
