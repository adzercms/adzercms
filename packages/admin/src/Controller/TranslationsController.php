<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Admin\TextForm;
use AdzerCMS\Core\Account\Role;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/references/translations')]
#[IsGranted(Role::ADMIN)]
final class TranslationsController extends AbstractController
{
    public const string CHANGED = 'admin-translations';

    public function __construct(private readonly TextForm $form)
    {
    }

    #[Route('/{locale}/{domain}/{message}', name: 'admin_translation', requirements: ['message' => '[^/]+'], methods: ['GET', 'POST'])]
    public function translation(string $locale, string $domain, string $message, Request $request): Response
    {
        $text = $this->form->text($locale, $domain, $message) ?? throw $this->createNotFoundException();
        $posted = $request->isMethod('POST');
        $error = $posted ? $this->form->save($locale, $domain, $message, $request->request->has('reset') ? '' : $request->request->getString('value')) : null;
        $saved = $posted && null === $error;
        if ($saved) {
            $text = $this->form->text($locale, $domain, $message);
        }

        $response = $this->render('@Admin/admin/_translation.html.twig', [
            'place' => $text['place']['label'] ?? null,
            'locale' => $locale,
            'domain' => $domain,
            'message' => $message,
            'catalog' => $text['source'],
            'opened' => $text['opened'],
            'value' => null === $error ? $text['stored'] ?? $text['source'] : $request->request->getString('value'),
            'stored' => null !== $text['stored'],
            'error' => $error,
        ]);

        if ($saved) {
            $response->headers->set('HX-Trigger', self::CHANGED);
        }

        return $response;
    }
}
