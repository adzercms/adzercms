<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramApp;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Session\Embedded;
use AdzerCMS\Core\Ui\Entries;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class Head implements Fragment
{
    public function __construct(private RequestStack $requests, private Entries $entries)
    {
    }

    public function place(): string
    {
        return self::HEAD;
    }

    public function fragment(?int $subject): ?array
    {
        $request = $this->requests->getMainRequest();

        return null === $request || TelegramApp::SERVICE !== Embedded::app($request)
            ? null
            : ['template' => '@TelegramApp/_head.html.twig', 'context' => ['home' => null === $subject ? $this->entries->home() : $this->entries->landing($subject)]];
    }
}
