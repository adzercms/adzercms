<?php

declare(strict_types=1);

namespace AdzerCMS\Leads\Controller;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Leads\Intake;
use AdzerCMS\Leads\LeadForm;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/lead', defaults: [Hosts::ROLE => Hosts::SITE])]
final class LeadController extends AbstractController
{
    private const WINDOW = '@Leads/_lead.html.twig';
    private const HOME = '/';
    private const FILES = 'files';

    public function __construct(private readonly Intake $intake, private readonly LeadForm $form)
    {
    }

    #[Route('', name: 'leads_window', methods: ['GET'])]
    public function window(Request $request): Response
    {
        return $this->render(self::WINDOW, $this->form->context($request->query));
    }

    #[Route('', name: 'leads_take', methods: ['POST'])]
    public function take(Request $request, #[CurrentUser] ?User $user): Response
    {
        $page = (string) parse_url(Back::of($request, self::HOME), \PHP_URL_PATH);
        $refusals = $this->intake->take($request, $request->files->all(self::FILES), $page, $user);

        return [] === $refusals
            ? $this->render('@Leads/_taken.html.twig', ['topic' => Intake::topic($request->request)])
            : $this->render(self::WINDOW, $this->form->context($request->request, $refusals));
    }
}
