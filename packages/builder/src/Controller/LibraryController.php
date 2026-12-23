<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Controller;

use AdzerCMS\Builder\Document;
use AdzerCMS\Builder\Previews;
use AdzerCMS\Core\Account\Role;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(Role::USER)]
final class LibraryController extends AbstractController
{
    public const PREVIEWS = '_previews';

    private const PLACE = '/previews';

    #[Route(EditorController::ON_SITE.self::PLACE, name: EditorController::EDITOR.self::PREVIEWS, requirements: EditorController::NUMBERS, defaults: EditorController::SITE, methods: ['GET'])]
    #[Route(EditorController::IN_PROJECT.self::PLACE, name: EditorController::PROJECT.self::PREVIEWS, requirements: EditorController::NUMBERS, defaults: EditorController::OF_PROJECT, methods: ['GET'])]
    public function previews(Document $document, Previews $previews): JsonResponse
    {
        return $this->json($previews->of($document));
    }
}
