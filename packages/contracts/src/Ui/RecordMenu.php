<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

// ACMS-UI-0259
interface RecordMenu
{
    public const USER = 'user';

    public function record(): string;

    /** @return list<RecordItem> */
    public function items(): array;
}
