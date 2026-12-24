<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects\Controller;

use AdzerCMS\Builder\Controller\EditorController;
use AdzerCMS\Builder\Documents;
use AdzerCMS\BuilderProjects\ProjectDocuments;
use AdzerCMS\Core\Account\Role;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/builder/projects/{project}/pages/{id}/editor', name: self::EDITOR, requirements: ['id' => '\d+', 'project' => '\d+'], defaults: [Documents::SOURCE => ProjectDocuments::class])]
#[IsGranted(Role::USER)]
final class ProjectEditorController extends EditorController
{
    public const EDITOR = 'builder_project_editor';
}
