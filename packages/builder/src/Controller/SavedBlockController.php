<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Controller;

use AdzerCMS\Builder\Document;
use AdzerCMS\Builder\PageDocument;
use AdzerCMS\Builder\SavedBlocks;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted(Role::USER)]
final class SavedBlockController extends AbstractController
{
    public const SAVE = '_saved';
    public const DROP = '_saved_drop';
    public const NAME = 'name';
    public const SAVED = 'saved';

    private const PLACE = '/saved';
    private const ONE = self::PLACE.'/{'.self::SAVED.'}/drop';
    private const NUMBERS = EditorController::NUMBERS + [self::SAVED => '\d+'];

    public function __construct(
        private readonly SavedBlocks $blocks,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(EditorController::ON_SITE.self::PLACE, name: EditorController::EDITOR.self::SAVE, requirements: EditorController::NUMBERS, defaults: EditorController::SITE, methods: ['POST'])]
    #[Route(EditorController::IN_PROJECT.self::PLACE, name: EditorController::PROJECT.self::SAVE, requirements: EditorController::NUMBERS, defaults: EditorController::OF_PROJECT, methods: ['POST'])]
    public function save(Document $document, Request $request): JsonResponse
    {
        $sent = $request->request;
        $style = json_decode($sent->getString(PageDocument::STYLE), true);
        $saved = $this->blocks->save(
            $document,
            $sent->getString(self::NAME),
            $sent->getString(PageDocument::TYPE),
            PageDocument::values(json_decode($sent->getString(PageDocument::VALUES), true)),
            \is_array($style) ? $style : null,
            $sent->getBoolean(PageDocument::WINDOW),
        );

        return $saved instanceof Refusal
            ? $this->json(['message' => $saved->reason->trans($this->translator)], Response::HTTP_UNPROCESSABLE_ENTITY)
            : $this->json($this->blocks->entry($document, $saved));
    }

    #[Route(EditorController::ON_SITE.self::ONE, name: EditorController::EDITOR.self::DROP, requirements: self::NUMBERS, defaults: EditorController::SITE, methods: ['POST'])]
    #[Route(EditorController::IN_PROJECT.self::ONE, name: EditorController::PROJECT.self::DROP, requirements: self::NUMBERS, defaults: EditorController::OF_PROJECT, methods: ['POST'])]
    public function drop(Document $document, int $saved): Response
    {
        $this->blocks->drop($document, $this->blocks->find($document, $saved) ?? throw $this->createNotFoundException());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
