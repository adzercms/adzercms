<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects\Tests;

use AdzerCMS\BuilderProjects\Entity\Project;
use AdzerCMS\BuilderProjects\Entity\ProjectBlock;
use AdzerCMS\BuilderProjects\Entity\ProjectPage;
use AdzerCMS\BuilderProjects\Entity\ProjectVersion;
use AdzerCMS\BuilderProjects\ProjectAccess;
use AdzerCMS\BuilderProjects\ProjectAlbums;
use AdzerCMS\BuilderProjects\Versions;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Moderation\Decision;

trait Templates
{
    private function home(User $owner, string $name, ProjectAccess $access): ProjectPage
    {
        $project = new Project($owner, $name);
        $project->setAccess($access);
        $home = new ProjectPage($project, $name, '/');
        $home->place(1);
        $this->em->persist($project);
        $this->em->persist($home);
        $this->em->flush();

        return $home;
    }

    private function site(User $owner, ProjectAccess $access): ProjectPage
    {
        $home = $this->home($owner, 'Fiber', $access);
        $about = new ProjectPage($home->getProject(), 'About', '/about');
        $about->place(2);
        $this->em->persist($about);
        $this->em->flush();
        $picture = self::service(ProjectAlbums::class)->of($home->getProject())->store($this->picture('hero.png'));
        $this->em->persist(new ProjectBlock($home, 'hero', ['title' => 'Fiber', 'picture' => $picture]));
        $this->em->persist(new ProjectBlock($about, 'text', ['title' => 'Our team', 'text' => 'Fiber since 2020']));
        $promo = new ProjectBlock($about, 'text', ['title' => 'A week free']);
        $promo->mark('promo', true);
        $promo->place(1);
        $this->em->persist($promo);
        $this->em->flush();

        return $home;
    }

    private function version(Project $project, Decision $decision): ProjectVersion
    {
        $project = $this->reread($project);
        $version = self::service(Versions::class)->submit($project, $project->getName(), $this->picture('cover.png'));
        self::assertInstanceOf(ProjectVersion::class, $version);
        $version->decide($decision);
        $this->em->flush();

        return $version;
    }
}
