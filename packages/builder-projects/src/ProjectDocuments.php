<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects;

use AdzerCMS\Builder\DocumentSource;
use AdzerCMS\BuilderProjects\Repository\ProjectBlockRepository;
use AdzerCMS\BuilderProjects\Repository\ProjectPageRepository;
use AdzerCMS\BuilderProjects\Repository\ProjectSavedBlockRepository;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Pages\Site;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class ProjectDocuments implements DocumentSource
{
    public function __construct(
        private ProjectPageRepository $pages,
        private ProjectBlockRepository $blocks,
        private ProjectSavedBlockRepository $saved,
        private ProjectAlbums $albums,
        private Projects $projects,
        private Site $site,
        private Security $security,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function document(Request $request): ?ProjectDocument
    {
        $user = $this->security->getUser();
        $page = $user instanceof User ? $this->pages->owned($user, $request->attributes->getInt('project'), $request->attributes->getInt('id')) : throw new AccessDeniedException();

        return null === $page ? null : new ProjectDocument($page, $this->pages, $this->blocks, $this->saved, $this->albums->of($page->getProject()), $this->projects, $this->site, $this->urls);
    }
}
