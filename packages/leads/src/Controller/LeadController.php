<?php

declare(strict_types=1);

namespace AdzerCMS\Leads\Controller;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Leads\Intake;
use AdzerCMS\Leads\LeadSettings;
use AdzerCMS\Leads\Subjects;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/lead', defaults: [Hosts::ROLE => Hosts::SITE])]
final class LeadController extends AbstractController
{
    private const HOME = '/';
    private const FILES = 'files';

    public function __construct(
        private readonly Intake $intake,
        private readonly Subjects $subjects,
        private readonly LeadSettings $settings,
    ) {
    }

    #[Route('', name: 'leads_window', methods: ['GET'])]
    public function window(Request $request): Response
    {
        return $this->form($request->query, []);
    }

    #[Route('', name: 'leads_take', methods: ['POST'])]
    public function take(Request $request): Response
    {
        $page = (string) parse_url(Back::of($request, self::HOME), \PHP_URL_PATH);
        $refusals = $this->intake->take($request, $request->files->all(self::FILES), $page);

        return [] === $refusals ? $this->render('@Leads/_taken.html.twig') : $this->form($request->request, $refusals);
    }

    /** @param array<string, Refusal> $refusals */
    private function form(ParameterBag $input, array $refusals): Response
    {
        return $this->render('@Leads/_lead.html.twig', [
            'topic' => Intake::topic($input),
            'input' => $input->all(),
            'refusals' => $refusals,
            'subjects' => $this->subjects->fields($input),
            'allowance' => $this->settings->attachments(),
        ]);
    }
}
