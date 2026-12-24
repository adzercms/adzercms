<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Ui\PageEditor;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Shop\Controller\Admin\ProductController;
use AdzerCMS\Shop\Controller\StorefrontController;
use AdzerCMS\Shop\Place\ProductTabs;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class OpenedRecord implements PageEditor
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function address(string $route, array $parameters): ?string
    {
        return match ($route) {
            StorefrontController::PRODUCT => $this->urls->generate(ProductController::PRODUCT, ['id' => $parameters['id']]),
            StorefrontController::CATEGORY => $this->urls->generate(ProductTabs::CATEGORIES, [Table::RECORD => $parameters['id']]),
            default => null,
        };
    }
}
