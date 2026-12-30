<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Admin\ModuleGuides;
use AdzerCMS\Admin\SettingForm;
use AdzerCMS\Admin\SettingPages;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Notice\Channels;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Site\ZoneTabs;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Fragment as Ui;
use AdzerCMS\Core\Ui\PageTabs;
use AdzerCMS\Core\Ui\StaleGuard;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

#[Route('/admin/settings')]
#[IsGranted(Role::ADMIN)]
final class SettingsController extends AbstractController
{
    private const CREDENTIALS = 'credentials/';

    public function __construct(
        private readonly Catalog $catalog,
        private readonly SettingPages $pages,
        private readonly SettingForm $form,
        private readonly Channels $channels,
        private readonly ZoneTabs $zones,
        private readonly ModuleGuides $guides,
        private readonly PageTabs $sheets,
    ) {
    }

    #[Route('/{page?}', name: 'admin_settings', requirements: ['page' => new EnumRequirement(Page::class)], methods: ['GET', 'POST'])]
    public function system(?Page $page, Request $request): Response
    {
        $system = $this->pages->system();
        $page ??= Page::from((string) array_key_first($system));
        $fields = $system[$page->value] ?? throw $this->createNotFoundException();

        return $this->page($request, $fields, $page->label(), [], $this->pages->menu($page, null), 'admin_settings', ['page' => $page->value], Fragment::ADMIN_SETTINGS.$page->value);
    }

    #[Route('/modules/{key}/{page?}', name: SettingPages::MODULE_ROUTE, methods: ['GET', 'POST'])]
    public function module(string $key, ?string $page, Request $request): Response
    {
        $fields = $this->catalog->modules()[$key] ?? throw $this->createNotFoundException();
        $title = $this->pages->title($key) ?? throw $this->createNotFoundException();

        return null === $page
            ? $this->page($request, $fields, $title, $this->pages->guide($key), $this->pages->menu(null, $key), SettingPages::MODULE_ROUTE, ['key' => $key], Fragment::ADMIN_SETTINGS_MODULE.$key, $this->guides->link($key))
            : $this->sheet($request, $key, $page);
    }

    // ACMS-CORE-1381
    private function sheet(Request $request, string $key, string $page): Response
    {
        $tabs = $this->sheets->of(Tabs::ADMIN_SETTINGS_MODULE.$key, null);
        $fragment = $this->sheets->render($tabs, $page, null, $request, ['key' => $key, 'page' => $page]) ?? throw $this->createNotFoundException();

        return $request->headers->has('HX-Request')
            ? $this->render($fragment['template'], $fragment['context'])
            : $this->render('@Admin/admin/settings_sheet.html.twig', [
                'menu' => $this->pages->menu(null, $key, $page),
                'label' => $tabs[$page]['tab']->label,
                'fragment' => $fragment,
                'actions' => $fragment['actions'] ?? [],
            ]);
    }

    #[Route('/credentials/{key}', name: 'admin_settings_credentials', methods: ['GET', 'POST'])]
    public function credential(string $key, Request $request): Response
    {
        $fields = $this->catalog->credential($key);

        if ([] === $fields) {
            throw $this->createNotFoundException();
        }

        $record = self::CREDENTIALS.$key;
        $entered = $request->request->all('value');
        $back = Back::of($request, $this->generateUrl('admin_settings'));
        if ($request->request->getBoolean('drop')) {
            $this->form->clear($fields);
            $this->addFlash('success', t('admin.credentials.cleared'));
            $this->subscribe();

            return $this->redirect($back);
        }

        $saved = $request->isMethod('POST') ? $this->form->keep($record, $fields, $entered) : null;
        if (\is_bool($saved)) {
            foreach ($this->form->faults() as $fault) {
                $this->addFlash('error', $fault);
            }
            if ($saved) {
                $this->addFlash('success', t('admin.credentials.saved'));
            }
            $this->subscribe();

            return Ui::go($back);
        }

        $values = $this->form->values($fields, $entered);

        return $this->render('@Theme/_credentials.html.twig', [
            'stored' => $this->form->stored($record, $fields),
            'refusals' => null === $saved ? [] : StaleGuard::fields($saved),
            'action' => $this->generateUrl('admin_settings_credentials', ['key' => $key]),
            'fields' => array_map(fn (Field $field): array => [
                'name' => \sprintf('value[%s]', $field->name),
                'label' => $field->label,
                'secret' => Type::Secret === $field->type,
                'stored' => Type::Secret === $field->type && $this->form->filled([$field]),
                'value' => $values[$field->name],
            ], $fields),
            'clearable' => $this->form->filled($fields),
        ]);
    }

    private function subscribe(): void
    {
        foreach ($this->channels->subscribe() as $bot => $failure) {
            $this->addFlash('warning', t('admin.credentials.webhook', ['bot' => $bot, 'failure' => $failure]));
        }
    }

    /**
     * @param list<Field>                 $fields
     * @param list<TranslatableInterface> $guide
     * @param list<mixed>                 $menu
     * @param array<string, string>       $params
     */
    private function page(Request $request, array $fields, TranslatableInterface $label, array $guide, array $menu, string $route, array $params, string $place, ?string $manual = null): Response
    {
        $zone = $this->zones->chosen();
        $zones = array_any($fields, static fn (Field $field): bool => $field->zoned) ? $this->zones->tabs($route, $params) : [];
        $record = $place;
        if (null === $zone) {
            $fields = Catalog::main($fields);
        } else {
            if ([] === $zones) {
                throw $this->createNotFoundException();
            }
            $fields = Catalog::at($fields, $zone);
            $params += $this->zones->query($zone);
            $record = Field::key($place, $zone);
        }

        $saved = $request->isMethod('POST') ? $this->form->save($record, $fields, $request, $route, $params) : null;
        if (\is_bool($saved)) {
            if ($saved) {
                $this->addFlash('success', t('admin.settings.saved'));
            }

            foreach ($this->form->faults() as $fault) {
                $this->addFlash('error', $fault);
            }

            return $this->redirectToRoute($route, $params);
        }

        return $this->render('@Admin/admin/settings.html.twig', [
            'menu' => $menu,
            'label' => $label,
            'manual' => $manual,
            'zones' => $zones,
            'guide' => null === $zone ? $guide : [],
            'stored' => $this->form->stored($record, SettingForm::own($fields)),
            'refusals' => null === $saved ? [] : StaleGuard::fields($saved),
            'values' => $this->form->values($fields, $request->request->all('value')),
            'inherited' => $this->form->inherited($fields, $zone),
            'sections' => $this->form->sections($fields),
            'place' => null === $zone ? $place : null,
        ], new Response(status: null === $saved ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
