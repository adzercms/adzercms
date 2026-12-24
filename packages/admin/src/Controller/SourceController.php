<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Admin\ModuleSources;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Composer\Artifacts;
use AdzerCMS\Core\Entity\ModuleSource;
use AdzerCMS\Core\Module\Sources;
use AdzerCMS\Core\Security\ModuleVoter;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Ui\Stored;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/admin/settings/sources')]
#[IsGranted(Role::ADMIN)]
#[IsGranted(ModuleVoter::MANAGE)]
final class SourceController extends AbstractController
{
    public function __construct(private readonly Sources $sources, private readonly Artifacts $artifacts, private readonly GuardedSave $saves)
    {
    }

    #[Route('/new', name: 'admin_source_new', methods: ['GET', 'POST'])]
    public function add(Request $request): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->render('@Admin/admin/_source_new.html.twig');
        }

        $refusal = $this->sources->add($request->request->getString('url'));
        $this->addFlash(null === $refusal ? 'success' : 'error', $refusal->reason ?? t('admin.sources.added'));

        return $this->page();
    }

    #[Route('/zip', name: 'admin_source_zip', methods: ['GET', 'POST'])]
    public function zip(Request $request): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->render('@Admin/admin/_source_zip.html.twig');
        }

        $file = $request->files->get('archive');
        $refusal = $file instanceof UploadedFile ? $this->artifacts->upload($file) : new Refusal(t('core.module.zip.unreadable'));
        $this->addFlash(null === $refusal ? 'success' : 'error', $refusal->reason ?? t('admin.sources.uploaded'));

        return $this->page();
    }

    #[Route('/zip/drop', name: 'admin_source_zip_drop', methods: ['POST'])]
    public function zipDrop(Request $request): Response
    {
        $this->artifacts->drop($request->request->getString('package'), $request->request->getString('version'));
        $this->addFlash('success', t('admin.sources.dropped'));

        return $this->page();
    }

    #[Route('/{id}/credentials', name: 'admin_source_credentials', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function credentials(ModuleSource $source, Request $request): Response
    {
        $input = $request->request;
        if ($input->getBoolean('drop')) {
            $this->sources->revoke($source);
            $this->addFlash('success', t('admin.credentials.cleared'));

            return $this->page();
        }

        $refusal = null;
        if ($request->isMethod('POST')) {
            $refusal = $this->saves->record($source, static fn (): Stored => self::stored($source), function () use ($source, $input): null {
                $this->sources->grant($source, $input->getString('login'), $input->getString('token'));

                return null;
            });
            if (null === $refusal) {
                $this->addFlash('success', t('admin.credentials.saved'));

                return Fragment::go($this->generateUrl('admin_settings', ['page' => ModuleSources::PAGE->value]));
            }
        }

        return $this->render('@Theme/_credentials.html.twig', [
            'stored' => self::stored($source),
            'refusals' => null === $refusal ? [] : StaleGuard::fields($refusal),
            'action' => $this->generateUrl('admin_source_credentials', ['id' => $source->getId()]),
            'fields' => [
                ['name' => 'login', 'label' => t('admin.sources.login'), 'secret' => false, 'value' => null === $refusal ? $source->getLogin() : $input->getString('login')],
                ['name' => 'token', 'label' => t('admin.sources.token'), 'secret' => true, 'stored' => null !== $source->getTokenCipher()],
            ],
            'clearable' => null !== $source->getTokenCipher() || null !== $source->getLogin(),
        ]);
    }

    #[Route('/{id}/drop', name: 'admin_source_drop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function drop(ModuleSource $source): Response
    {
        $this->sources->drop($source);
        $this->addFlash('success', t('admin.sources.dropped'));

        return $this->page();
    }

    private static function stored(ModuleSource $source): Stored
    {
        return new Stored('module_source/'.$source->getId(), [$source->getLogin(), $source->getTokenCipher()]);
    }

    private function page(): RedirectResponse
    {
        return $this->redirectToRoute('admin_settings', ['page' => ModuleSources::PAGE->value]);
    }
}
