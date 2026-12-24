<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Journal\JournalRows;
use AdzerCMS\Core\Journal\Suspicions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(Role::ADMIN)]
final class JournalController extends AbstractController
{
    private const LIST = 'admin_journal';
    private const SUSPICIONS = 'admin_journal_suspicions';

    public function __construct(private readonly Suspicions $suspicions)
    {
    }

    #[Route('/admin/journal', name: self::LIST, methods: ['GET'])]
    public function index(Request $request, JournalRows $rows): Response
    {
        $listing = $rows->listing($request, self::LIST);

        return $request->headers->has('HX-Request')
            ? $this->render('@Admin/admin/_journal.html.twig', $listing)
            : $this->render('@Admin/admin/journal.html.twig', $listing + ['suspicious' => false, 'suspicions' => \count($this->suspicions->all())]);
    }

    #[Route('/admin/journal/suspicious', name: self::SUSPICIONS, methods: ['GET'])]
    public function suspicions(Request $request): Response
    {
        $suspicions = $this->suspicions->all();
        $listing = $this->suspicions->listing($request, self::SUSPICIONS, $suspicions);

        return $request->headers->has('HX-Request')
            ? $this->render('@Admin/admin/_suspicions.html.twig', $listing)
            : $this->render('@Admin/admin/journal.html.twig', $listing + ['suspicious' => true, 'suspicions' => \count($suspicions)]);
    }
}
