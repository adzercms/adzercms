<?php

declare(strict_types=1);

namespace AdzerCMS\Posts\Controller;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Posts\Entity\Publication;
use AdzerCMS\Posts\Publications;
use AdzerCMS\Posts\PublicationState;
use AdzerCMS\Posts\Repository\PublicationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/admin/posts')]
#[IsGranted(Role::ADMIN)]
final class PublicationController extends AbstractController
{
    private const LIST = 'admin_posts';

    public function __construct(private readonly Publications $publications, private readonly PublicationRepository $repository)
    {
    }

    #[Route('', name: self::LIST, methods: ['GET'])]
    public function index(Request $request): Response
    {
        $channels = $this->publications->channels();
        $table = Table::of($request, self::LIST, [
            Column::of('at', t('posts.column.at'), 'p.createdAt'),
            Column::of('title', t('posts.column.title'), 'p.title'),
            Column::of('channel', t('posts.column.channel'), 'p.channel')->aside(),
            Column::of('state', t('core.column.status'), 'p.state'),
            Column::plain('actions'),
        ], 'at', t([] === $channels ? 'posts.unconnected' : 'posts.empty'), false, filters: [
            Filter::search(),
            Filter::cases('state', t('core.column.status'), PublicationState::cases())->on('p.state'),
        ]);
        $context = ['table' => $table, 'rows' => $this->repository->listing($table), 'channels' => $channels];

        if ($request->headers->has('HX-Request')) {
            return $this->render('@Posts/admin/_publications.html.twig', $context);
        }

        return $this->render('@Posts/admin/publications.html.twig', $context);
    }

    #[Route('/{id}/repeat', name: 'admin_post_repeat', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function repeat(Publication $publication, Request $request): Response
    {
        return $this->done($request, $this->publications->repeat($publication) ? 'posts.repeated' : null);
    }

    #[Route('/{id}/drop', name: 'admin_post_drop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function drop(Publication $publication, Request $request): Response
    {
        return $this->done($request, $this->publications->drop($publication) ? 'posts.dropped' : null);
    }

    private function done(Request $request, ?string $message): Response
    {
        $this->addFlash(...null === $message ? ['error', t('posts.refusal.state')] : ['success', t($message)]);

        return $this->redirect(Back::of($request, $this->generateUrl(self::LIST)));
    }
}
