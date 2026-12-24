<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Place;

use AdzerCMS\Core\Account\Role;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 40)]
final readonly class EditButton implements ProductActions
{
    public function __construct(private Security $security)
    {
    }

    public function actions(array $products): array
    {
        if (!$this->security->isGranted(Role::ADMIN)) {
            return [];
        }

        $buttons = [];
        foreach ($products as $product) {
            $buttons[(int) $product->getId()] = ['template' => '@Shop/_edit_button.html.twig', 'context' => ['product' => $product]];
        }

        return $buttons;
    }
}
