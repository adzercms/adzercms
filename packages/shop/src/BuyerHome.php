<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 10)]
final readonly class BuyerHome implements Fragment
{
    private const int LATEST = 3;

    public function __construct(private UserRepository $users, private Orders $orders)
    {
    }

    public function place(): string
    {
        return self::CABINET_HOME;
    }

    public function fragment(?int $subject): ?array
    {
        $buyer = null === $subject ? null : $this->users->find($subject);

        return null === $buyer ? null : ['template' => '@Shop/cabinet/_home.html.twig', 'context' => ['orders' => $this->orders->latest($buyer, self::LATEST)]];
    }
}
