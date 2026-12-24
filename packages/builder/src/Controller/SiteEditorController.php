<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Controller;

use AdzerCMS\Builder\Documents;
use AdzerCMS\Builder\SiteDocuments;
use AdzerCMS\Core\Account\Role;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/pages/{id}/builder', name: self::EDITOR, requirements: ['id' => '\d+'], defaults: [Documents::SOURCE => SiteDocuments::class])]
#[IsGranted(Role::ADMIN)]
final class SiteEditorController extends EditorController
{
    public const EDITOR = 'admin_page_builder';
}
