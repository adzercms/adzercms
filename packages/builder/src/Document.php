<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use AdzerCMS\Builder\Entity\Project;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\SiteLink;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Entity\BlockRecord;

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

    public function album(): Album;

    public function project(): ?Project;

    /** @param list<array{array<string, string>, array<string, array<string, array<string, string>>>}> $blocks */
    public function sizeRefusal(array $blocks): ?Refusal;

    public function picturesRefusal(int $added): ?Refusal;

    public function touch(): void;

    /** @return array{title: string, description: string, card: ?string, header: bool, footer: bool, heading: ?string, tabs: list<array{label: string, href: string, active: bool}>, blocks: list<array<string, mixed>>, style: string, fonts: list<string>, appears: bool, schema: list<array<string, mixed>>} */
    public function view(): array;

    /** @return list<SiteLink>|null */
    public function menu(): ?array;

    /** @return array{string, array<string, int>} */
    public function route(): array;

    /** @return array{string, array<string, int>} */
    public function exit(): array;

    /** @return array{string, array<string, int>} */
    public function picture(): array;
}
