<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use AdzerCMS\Builder\Controller\EditorController;
use AdzerCMS\Builder\Entity\SavedRecord;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Pages\Blocks;
use AdzerCMS\Pages\BlockStyle;
use AdzerCMS\Pages\Entity\BlockRecord;
use AdzerCMS\Pages\PhotoAlbum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final readonly class SavedBlocks
{
    public const LIMIT = 50;

    public function __construct(
        private Blocks $types,
        private PageDocument $documents,
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    /** @return list<array{id: int, name: string, type: string, values: object, style: object, window: bool, question: string, drop: string}> */
    public function entries(Document $document): array
    {
        $shown = array_filter($document->saved(), fn (SavedRecord $block): bool => null !== $this->types->find($block->getType()));

        return array_values(array_map(fn (SavedRecord $block): array => $this->entry($document, $block), $shown));
    }

    /** @return array{id: int, name: string, type: string, values: object, style: object, window: bool, question: string, drop: string} */
    public function entry(Document $document, SavedRecord $block): array
    {
        [$route, $parameters] = $document->route();
        $id = (int) $block->getId();

        return [
            PageDocument::ID => $id,
            PageDocument::NAME => $block->getName(),
            PageDocument::TYPE => $block->getType(),
            PageDocument::VALUES => (object) $block->getValues(),
            PageDocument::STYLE => (object) $block->getStyle(),
            PageDocument::WINDOW => $block->isWindowed(),
            'question' => $this->translator->trans('builder.own.drop_confirm', ['name' => $block->getName()]),
            'drop' => $this->urls->generate($route.EditorController::DROP, $parameters + [EditorController::SAVED => $id]),
        ];
    }

    public function find(Document $document, int $id): ?SavedRecord
    {
        return array_find($document->saved(), static fn (SavedRecord $block): bool => $block->getId() === $id);
    }

    /**
     * @param array<string, string>|null $values
     * @param array<mixed>|null          $style
     */
    public function save(Document $document, string $name, string $type, ?array $values, ?array $style, bool $windowed): SavedRecord|Refusal
    {
        $name = trim($name);
        $kind = $this->types->find($type);
        $held = $document->saved();
        if (null === $kind || null === $values || null === $style) {
            return new Refusal(t('builder.refusal.document'));
        }
        if ('' === $name || mb_strlen($name) > SavedRecord::NAME) {
            return new Refusal(t('builder.refusal.name', ['limit' => SavedRecord::NAME]));
        }
        if (\count($held) >= self::LIMIT) {
            return new Refusal(t('builder.refusal.saved', ['limit' => self::LIMIT]));
        }
        $values = $this->documents->stored($kind, $values, $document->album());
        $style = $values instanceof Refusal ? $values : BlockStyle::rules($style, $document->album());
        if ($values instanceof Refusal || $style instanceof Refusal) {
            return $style;
        }
        $refusal = $document->sizeRefusal([...array_map(static fn (BlockRecord $block): array => [$block->getValues(), $block->getStyle()], $document->blocks()), [$values, $style]]);
        if (null !== $refusal) {
            return $refusal;
        }

        $block = $document->keep($name, $type, $values);
        $block->restyle($style);
        $block->mark('', $windowed);
        $block->place(1 + max([0, ...array_map(static fn (SavedRecord $one): int => $one->getPosition(), $held)]));
        $this->em->persist($block);
        $this->em->flush();

        return $block;
    }

    public function drop(Document $document, SavedRecord $block): void
    {
        $names = PhotoAlbum::records([$block]);
        $this->em->remove($block);
        $this->em->flush();
        $document->album()->drop($names);
    }
}
