<?php

declare(strict_types=1);

namespace AdzerCMS\Posts;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuGroup;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Posts\Repository\PublicationRepository;

use function Symfony\Component\Translation\t;

final readonly class PostsItems implements Menu
{
    public function __construct(private PublicationRepository $publications)
    {
    }

    public function items(Area $area): array
    {
        return Area::Admin === $area
            ? [new MenuItem('admin_posts', t('posts.menu'), 505, group: MenuGroup::Site, count: $this->publications->count(['state' => PublicationState::Refused]))]
            : [];
    }
}
