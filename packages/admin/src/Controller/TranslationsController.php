<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Admin\TranslationEditor;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\Text;
use AdzerCMS\Core\Text\Texts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/admin/references/translations')]
#[IsGranted(Role::ADMIN)]
final class TranslationsController extends AbstractController
{
    public const string CHANGED = 'admin-translations';

    public function __construct(
        private readonly Texts $texts,
        private readonly TranslationEditor $editor,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/{locale}/{domain}/{message}', name: 'admin_translation', requirements: ['message' => '[^/]+'], methods: ['GET', 'POST'])]
    public function translation(string $locale, string $domain, string $message, Request $request): Response
    {
        $catalogue = $this->texts->catalogue($locale);

        if (!$catalogue->defines($message, $domain)) {
            throw $this->createNotFoundException();
        }

        $catalog = $catalogue->get($message, $domain);
        $id = ['locale' => $locale, 'domain' => $domain, 'message' => $message];
        $stored = $this->em->find(Text::class, $id)?->value();
        $place = $this->editor->select($domain, $message, $catalog, $stored);
        if (null === $place) {
            throw $this->createNotFoundException();
        }

        $error = null;
        if ($request->isMethod('POST')) {
            $value = $request->request->has('reset') ? '' : $request->request->getString('value');
            $error = $this->editor->accepts($value) ? $this->texts->save($locale, $domain, $message, $value) : new Refusal(t('admin.translation.plain'));
            if (null === $error) {
                $stored = $this->em->find(Text::class, $id)?->value();
            }
        }

        $response = $this->render('@Admin/admin/_translation.html.twig', [
            'place' => $place['label'] ?? null,
            'locale' => $locale,
            'domain' => $domain,
            'message' => $message,
            'catalog' => $catalog,
            'opened' => $this->texts->shown($locale, $domain, $message),
            'value' => null === $error ? $stored ?? $catalog : $request->request->getString('value'),
            'stored' => null !== $stored,
            'error' => $error,
        ]);

        if ($request->isMethod('POST') && null === $error) {
            $response->headers->set('HX-Trigger', self::CHANGED);
        }

        return $response;
    }
}
