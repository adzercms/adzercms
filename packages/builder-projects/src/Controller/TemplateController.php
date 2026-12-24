<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects\Controller;

use AdzerCMS\BuilderProjects\Entity\ProjectVersion;
use AdzerCMS\BuilderProjects\Repository\ProjectVersionRepository;
use AdzerCMS\BuilderProjects\VersionShow;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Moderation\Decision;
use AdzerCMS\Core\Moderation\Moderation;
use AdzerCMS\Core\Seo\Unindexed;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Pages\Entity\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

#[Route('/admin/builder/templates')]
#[IsGranted(Role::ADMIN)]
final class TemplateController extends AbstractController
{
    public const LIST = 'admin_builder_templates';
    public const RECORD = 'admin_builder_template';
    public const PAGES = 'admin_builder_template_pages';

    public function __construct(
        private readonly ProjectVersionRepository $versions,
        private readonly Moderation $moderation,
        private readonly VersionShow $show,
    ) {
    }

    #[Route('', name: self::LIST, methods: ['GET'])]
    public function index(Request $request): Response
    {
        $table = Table::of($request, self::LIST, [
            Column::plain('cover'),
            Column::of('name', t('builderprojects.project.name'), 'v.name'),
            Column::of('access', t('builderprojects.access.column'), 'p.access')->aside(),
            Column::of('author', t('builderprojects.templates.author'), 'u.id')->aside(),
            Column::of('submitted', t('builderprojects.templates.submitted'), 'v.submitted'),
            Column::of('decision', t('core.column.status'), 'v.decision'),
        ], 'submitted', t('builderprojects.templates.empty'), ascending: false, filters: [
            Filter::search(),
            Filter::cases('decision', t('core.column.status'), Decision::cases())->on('v.decision'),
        ]);
        $context = ['table' => $table, 'rows' => $this->versions->page($table)];

        return $request->headers->has('HX-Request')
            ? $this->render('@BuilderProjects/admin/_templates.html.twig', $context)
            : $this->render('@BuilderProjects/admin/templates.html.twig', $context);
    }

    #[Route('/{id}', name: self::RECORD, requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(ProjectVersion $version): Response
    {
        return $this->card($version);
    }

    #[Route('/{id}/pages/{path}', name: self::PAGES, requirements: ['id' => '\d+', VersionShow::PATH => Page::SEGMENTS], defaults: [VersionShow::PATH => '', Unindexed::ROUTE => true], methods: ['GET'], options: ['utf8' => true])]
    public function pages(ProjectVersion $version, string $path, Request $request): Response
    {
        return $this->render(VersionShow::TEMPLATE, ['view' => $this->show->view($request, $version, $path, self::PAGES, ['id' => (int) $version->getId()])]);
    }

    #[Route('/{id}/decide', name: 'admin_builder_template_decide', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function decide(ProjectVersion $version, Request $request): Response
    {
        $refusal = $this->moderation->decide($version, Decision::tryFrom($request->request->getString(Moderation::DECISION)), $request->request->getString(Moderation::REASON));
        if (null !== $refusal) {
            return $this->card($version, $refusal->reason);
        }
        $this->addFlash('success', t('builderprojects.version.current', ['name' => $version->getName(), 'decision' => $version->getDecision()->label()]));

        return Fragment::go($this->generateUrl(self::LIST));
    }

    private function card(ProjectVersion $version, ?TranslatableInterface $error = null): Response
    {
        return $this->render('@BuilderProjects/admin/_template.html.twig', ['version' => $version, 'error' => $error]);
    }
}
