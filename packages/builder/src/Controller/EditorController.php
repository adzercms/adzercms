<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Controller;

use AdzerCMS\Builder\Document;
use AdzerCMS\Builder\FreeBlock;
use AdzerCMS\Builder\Icons;
use AdzerCMS\Builder\PageDocument;
use AdzerCMS\Builder\Previews;
use AdzerCMS\Builder\SavedBlocks;
use AdzerCMS\Builder\Video;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Ui\SiteNav;
use AdzerCMS\Leads\LeadForm;
use AdzerCMS\Pages\Anchor;
use AdzerCMS\Pages\Block;
use AdzerCMS\Pages\BlockForm;
use AdzerCMS\Pages\Blocks;
use AdzerCMS\Pages\BlockStyle;
use AdzerCMS\Pages\Category;
use AdzerCMS\Pages\Controller\Admin\BlockController;
use AdzerCMS\Pages\Entity\BlockRecord;
use AdzerCMS\Pages\Site;
use AdzerCMS\Pages\Style\Font;
use AdzerCMS\Pages\Style\Group;
use AdzerCMS\Pages\Style\Property;
use AdzerCMS\Pages\Style\Screen;
use AdzerCMS\Pages\Style\State;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

abstract class EditorController extends AbstractController
{
    public const DOCUMENT = 'document';
    public const STORED = 'stored';
    public const FIRST = 'first';
    public const DROP = '_saved_drop';
    public const SAVED = 'saved';

    private const FRAME = '_frame';
    private const SAVE = '_save';
    private const TYPE = '_type';
    private const FILL = '_type_fill';
    private const DRAW = '_type_draw';
    private const PICTURES = '_pictures';
    private const PREVIEWS = '_previews';
    private const KEEP = '_saved';
    private const FILES = 'files';
    private const DRAWN = 'block';
    private const DEVICES = [
        Screen::Desktop->value => ['icon' => 'desktop'],
        Screen::TabletWide->value => ['icon' => 'tablet-wide', 'width' => 1024],
        Screen::Tablet->value => ['icon' => 'tablet', 'width' => 768],
        Screen::Phone->value => ['icon' => 'phone-wide', 'width' => 568],
        Screen::PhoneNarrow->value => ['icon' => 'phone', 'width' => 375],
    ];

    public function __construct(
        private readonly PageDocument $document,
        private readonly Site $site,
        private readonly Blocks $types,
        private readonly BlockForm $form,
        private readonly SavedBlocks $saved,
        private readonly TranslatorInterface $translator,
        private readonly ?LeadForm $leads = null,
    ) {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function editor(Document $document): Response
    {
        $opened = $this->document->open($document);
        [$exit, $parameters] = $document->exit();
        $lead = $this->leads?->inline(null);

        return $this->render('@Builder/editor.html.twig', [
            'title' => $document->title(),
            'fields' => $document->fields(),
            'settings' => $document->settings(),
            'exit' => $this->generateUrl($exit, $parameters),
            'frame' => $this->url($document, self::FRAME),
            'save' => $this->url($document, self::SAVE),
            'version' => $opened[PageDocument::VERSION],
            'blocks' => array_map(fn (array $block): array => [...$block, PageDocument::VALUES => (object) $block[PageDocument::VALUES], PageDocument::STYLE => (object) $block[PageDocument::STYLE], 'dialog' => $block['available'] ? $this->opening($document, $block['type']) : null], $opened[PageDocument::BLOCKS]),
            'types' => array_map(fn (array $type): array => $type + ['dialog' => $this->opening($document, $type['type']), 'draw' => $this->url($document, self::DRAW, ['type' => $type['type']])], $this->document->types()),
            'saved' => $this->saved->entries($document),
            'keep' => $this->url($document, self::KEEP),
            'previews' => $this->url($document, self::PREVIEWS),
            'categories' => array_values(array_unique(array_map(static fn (Block $type): Category => $type->category(), $this->types->all()), \SORT_REGULAR)),
            'screens' => array_map(static fn (Screen $screen): array => [
                'id' => $screen->value,
                'media' => $screen->width(),
                'label' => t('builder.screen.'.$screen->value, ['from' => (string) $screen->start(), 'to' => (string) $screen->width()]),
            ] + self::DEVICES[$screen->value] + ['width' => $screen->start()], Screen::cases()),
            'sectors' => $this->sectors(),
            'states' => State::cases(),
            'pictures' => $document->album()->listed(),
            'upload' => $this->url($document, self::PICTURES),
            'accept' => implode(',', Photos::TYPES),
            'free' => FreeBlock::KEY,
            'base' => BlockStyle::BASE,
            'paint' => BlockStyle::PAINT,
            'faces' => Property::FACES,
            'elements' => array_map(fn (string $kind): array => ['kind' => $kind, 'label' => $this->translator->trans('builder.element.'.$kind), 'offered' => FreeBlock::LEAD !== $kind || null !== $lead], FreeBlock::kinds()),
            'lead' => $lead,
            'levels' => FreeBlock::LEVELS,
            'intervals' => FreeBlock::INTERVALS,
            'players' => Video::PLAYERS,
            'icons' => Icons::NAMES,
        ]);
    }

    #[Route('/pictures', name: self::PICTURES, methods: ['POST'])]
    public function upload(Document $document, Request $request): JsonResponse
    {
        $files = array_values(array_filter($request->files->all(self::FILES), static fn (mixed $file): bool => $file instanceof UploadedFile));
        $refusal = Photos::refusal($files) ?? $document->picturesRefusal(\count($files));
        $album = $document->album();

        return null === $refusal
            ? $this->json(['data' => array_map(static fn (UploadedFile $file): array => $album->entry($album->store($file)), $files)])
            : $this->json(['message' => $refusal->reason->trans($this->translator)], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[Route('', name: self::SAVE, methods: ['POST'])]
    public function save(Document $document, Request $request): JsonResponse
    {
        $sent = json_decode($request->request->getString(self::DOCUMENT), true);
        $outcome = \is_array($sent) ? $this->document->save($document, $sent) : new Refusal(t('builder.refusal.document'));
        if ($outcome instanceof Refusal) {
            return $this->json(['message' => $outcome->reason->trans($this->translator)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (isset($outcome[PageDocument::REFUSALS])) {
            return $this->json([
                'message' => array_values($outcome[PageDocument::REFUSALS])[0]->reason->trans($this->translator),
                PageDocument::SETTINGS => $this->renderView($document->fields(), ['input' => $sent[PageDocument::SETTINGS], 'refusals' => $outcome[PageDocument::REFUSALS], 'pick' => true]),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($outcome[PageDocument::REOPEN]) {
            $this->addFlash('success', t('builder.saved'));
        }

        return $this->json([
            'message' => $this->translator->trans('builder.saved'),
            PageDocument::REOPEN => $outcome[PageDocument::REOPEN],
            PageDocument::VERSION => $outcome[PageDocument::VERSION],
            PageDocument::BLOCKS => array_map(static fn (BlockRecord $block): array => [PageDocument::ID => $block->getId(), 'anchor' => Anchor::of($block)], $outcome[PageDocument::BLOCKS]),
        ]);
    }

    #[Route('/frame', name: self::FRAME, methods: ['GET'])]
    public function frame(Document $document, Request $request): Response
    {
        $menu = $document->menu();
        if (null !== $menu) {
            SiteNav::replace($request, $menu);
        }

        return $document->show(function () use ($document): Response {
            $view = $document->view();

            return $this->render('@Builder/frame.html.twig', ['view' => ['heading' => $view['title'], 'fonts' => Font::names(), 'heads' => Blocks::heads($this->types->all())] + $view]);
        });
    }

    #[Route('/types/{type}', name: self::TYPE, methods: ['POST'])]
    public function type(Document $document, string $type, Request $request): Response
    {
        $stored = PageDocument::values(json_decode($request->request->getString(self::STORED), true)) ?? throw new BadRequestException();

        return $this->dialog($document, $this->kind($type), $stored, [], $request);
    }

    #[Route('/types/{type}/fill', name: self::FILL, methods: ['POST'])]
    public function fill(Document $document, string $type, Request $request): Response
    {
        $block = $this->kind($type);
        [$values, $refusals] = $this->form->posted($block, $request, $document->album());
        if ([] !== $refusals) {
            return $this->dialog($document, $block, $request->request->all(BlockForm::VALUE), $refusals, $request);
        }

        return $this->drawn($document, $block, $values, $request);
    }

    #[Route('/types/{type}/draw', name: self::DRAW, methods: ['POST'])]
    public function draw(Document $document, string $type, Request $request): JsonResponse
    {
        $block = $this->kind($type);
        $values = PageDocument::values(json_decode($request->request->getString(self::STORED), true)) ?? throw new BadRequestException();
        $stored = $this->document->stored($block, $values, $document->album());

        return $stored instanceof Refusal
            ? $this->json(['message' => $stored->reason->trans($this->translator)], Response::HTTP_UNPROCESSABLE_ENTITY)
            : $this->drawn($document, $block, $stored, $request);
    }

    #[Route('/previews', name: self::PREVIEWS, methods: ['GET'])]
    public function previews(Document $document, Previews $previews): JsonResponse
    {
        return $this->json($document->show(static fn (): array => $previews->of($document)));
    }

    #[Route('/saved', name: self::KEEP, methods: ['POST'])]
    public function keep(Document $document, Request $request): JsonResponse
    {
        $sent = $request->request;
        $style = json_decode($sent->getString(PageDocument::STYLE), true);
        $saved = $this->saved->save(
            $document,
            $sent->getString(PageDocument::NAME),
            $sent->getString(PageDocument::TYPE),
            PageDocument::values(json_decode($sent->getString(PageDocument::VALUES), true)),
            \is_array($style) ? $style : null,
            $sent->getBoolean(PageDocument::WINDOW),
        );

        return $saved instanceof Refusal
            ? $this->json(['message' => $saved->reason->trans($this->translator)], Response::HTTP_UNPROCESSABLE_ENTITY)
            : $this->json($this->saved->entry($document, $saved));
    }

    #[Route('/saved/{'.self::SAVED.'}/drop', name: self::DROP, requirements: [self::SAVED => '\d+'], methods: ['POST'])]
    public function drop(Document $document, int $saved): Response
    {
        $this->saved->drop($document, $this->saved->find($document, $saved) ?? throw $this->createNotFoundException());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** @param array<string, string> $values */
    private function drawn(Document $document, Block $type, array $values, Request $request): JsonResponse
    {
        $html = $document->show(function () use ($document, $type, $values, $request): string {
            $view = $this->site->block($type, $values, self::DRAWN, $request->request->getBoolean(self::FIRST), $document->album(), true);

            return $this->renderView($view['template'], $view);
        });
        $response = $this->json([PageDocument::VALUES => $values, 'anchor' => self::DRAWN, 'html' => $html]);
        $response->headers->set('HX-Reswap', 'none');

        return $response;
    }

    /** @return list<array{id: string, name: string, properties: list<array{property: string, carrier: string, label: string, kind: string, keywords: list<array{id: string, css: string, label: string}>, units: list<string>, signed: bool, still: bool, hovers: bool}>}> */
    private function sectors(): array
    {
        $properties = [];
        foreach (Property::cases() as $property) {
            $properties[$property->group()->value][] = [
                'property' => $property->value,
                'carrier' => $property->carrier(),
                'label' => $property->label()->trans($this->translator),
                'kind' => $property->kind()->value,
                'keywords' => array_map(fn (string $keyword): array => ['id' => $keyword, 'css' => $property->css($keyword), 'label' => $property->word($keyword)->trans($this->translator)], $property->keywords()),
                'units' => $property->units(),
                'signed' => $property->signed(),
                'still' => $property->still(),
                'hovers' => $property->hovers(),
            ];
        }

        return array_map(fn (Group $group): array => ['id' => $group->value, 'name' => $group->label()->trans($this->translator), 'properties' => $properties[$group->value] ?? []], Group::cases());
    }

    /** @param array<string, string> $more */
    private function url(Document $document, string $action, array $more = []): string
    {
        [$route, $parameters] = $document->route();

        return $this->generateUrl($route.$action, $parameters + $more);
    }

    private function opening(Document $document, string $type): ?string
    {
        return [] === $this->kind($type)->fields() ? null : $this->url($document, self::TYPE, ['type' => $type]);
    }

    private function kind(string $key): Block
    {
        return $this->types->find($key) ?? throw $this->createNotFoundException();
    }

    /**
     * @param array<string, mixed> $values
     * @param list<Refusal>        $refusals
     */
    private function dialog(Document $document, Block $type, array $values, array $refusals, Request $request): Response
    {
        [$route, $parameters] = $document->picture();

        return $this->render(BlockController::DIALOG, [
            'action' => $this->url($document, self::FILL, ['type' => $type->key()]),
            'hidden' => [self::FIRST => $request->request->getBoolean(self::FIRST) ? '1' : ''],
            'submit' => 'builder.apply',
            'type' => $type,
            'types' => [],
            'values' => BlockForm::shown($type, $values),
            'refusals' => $refusals,
            'pick' => true,
            'album' => ['route' => $route, 'params' => $parameters],
        ]);
    }
}
