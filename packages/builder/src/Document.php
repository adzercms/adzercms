<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use AdzerCMS\Builder\Entity\SavedRecord;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\SiteLink;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Entity\BlockRecord;
use AdzerCMS\Pages\Site;

/** @phpstan-import-type Sheet from Site */
interface Document
{
    public function title(): string;

    /** @return array<string, string> */
    public function settings(): array;

    public function fields(): string;

    /**
     * @param array<string, string> $settings
     *
     * @return array<string, Refusal>
     */
    public function change(array $settings): array;

    /** @return list<BlockRecord> */
    public function blocks(): array;

    public function block(string $type): BlockRecord;

    /** @return list<SavedRecord> */
    public function saved(): array;

    /** @param array<string, string> $values */
    public function keep(string $name, string $type, array $values): SavedRecord;

    public function album(): Album;

    /** @param list<array{array<string, string>, array<string, array<string, array<string, string>>>}> $blocks */
    public function sizeRefusal(array $blocks): ?Refusal;

    public function picturesRefusal(int $added): ?Refusal;

    public function touch(): void;

    /** @return Sheet */
    public function view(): array;

    /**
     * @template T
     *
     * @param callable(): T $render
     *
     * @return T
     */
    public function show(callable $render): mixed;

    /** @return list<SiteLink>|null */
    public function menu(): ?array;

    /** @return array{string, array<string, int>} */
    public function route(): array;

    /** @return array{string, array<string, int>} */
    public function exit(): array;

    /** @return array{string, array<string, int>} */
    public function picture(): array;
}
