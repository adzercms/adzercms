<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Journal\JournalRows;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(Role::ADMIN)]
final class JournalController extends AbstractController
{
    private const LIST = 'admin_journal';

    #[Route('/admin/journal', name: self::LIST, methods: ['GET'])]
    public function index(Request $request, JournalRows $rows): Response
    {
        return $this->render($request->headers->has('HX-Request') ? '@Admin/admin/_journal.html.twig' : '@Admin/admin/journal.html.twig', $rows->listing($request, self::LIST));
    }
}
