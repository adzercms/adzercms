<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Admin\ModuleGuides;
use AdzerCMS\Admin\SettingForm;
use AdzerCMS\Admin\SettingPages;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Setting\Type;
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

use function Symfony\Component\Translation\t;

/**
 * @phpstan-import-type Block from SettingPages
 * @phpstan-import-type Entry from SettingPages
 */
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

    // ACMS-CORE-1382
    #[Route('/search', name: 'admin_settings_search', methods: ['GET'])]
    public function search(Request $request): Response
    {
        $term = trim($request->query->getString('q'));

        return $this->render('@Admin/admin/_settings_found.html.twig', ['asked' => '' !== $term, 'found' => $this->pages->found($term)]);
    }

    #[Route('/{page?}/{section?}', name: SettingPages::SYSTEM_ROUTE, requirements: ['page' => new EnumRequirement(Page::class)], methods: ['GET', 'POST'])]
    public function system(?Page $page, ?string $section, Request $request): Response
    {
        $entry = array_find($this->pages->pages(), static fn (array $entry): bool => null !== $entry['page'] && $entry['page'] === ($page ?? $entry['page']));

        return $this->opened($request, $entry, $section) ?? throw $this->createNotFoundException();
    }

    #[Route('/modules/{key}/{page?}', name: SettingPages::MODULE_ROUTE, methods: ['GET', 'POST'])]
    public function module(string $key, ?string $page, Request $request): Response
    {
        $entry = array_find($this->pages->pages(), static fn (array $entry): bool => $entry['module'] === $key) ?? throw $this->createNotFoundException();

        return $this->opened($request, $entry, $page) ?? $this->sheet($request, $key, (string) $page);
    }

    // ACMS-CORE-1383
    /** @param ?Entry $entry */
    private function opened(Request $request, ?array $entry, ?string $key): ?Response
    {
        $block = null === $entry ? null : $entry['blocks'][$key ?? array_key_first($entry['blocks'])] ?? null;

        return match (true) {
            null === $entry, null === $block => null,
            null === $key && '' !== $block['key'] => $this->redirect($block['href']),
            default => $this->page($request, $entry, $block),
        };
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
                'actions' => $fragment['actions'],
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
     * @param Entry $entry
     * @param Block $block
     */
    private function page(Request $request, array $entry, array $block): Response
    {
        ['route' => $route, 'module' => $module] = $entry;
        ['fields' => $fields, 'params' => $params] = $block;
        $zone = $this->zones->chosen();
        $zones = array_any($fields, static fn (Field $field): bool => $field->zoned) ? $this->zones->tabs($route, $params) : [];
        $place = rtrim($entry['place'].'/'.$block['key'], '/');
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
            'menu' => $this->pages->menu($entry['page'], $module, $block['key']),
            'label' => $block['label'],
            'manual' => null === $module ? null : $this->guides->link($module),
            'zones' => $zones,
            'guide' => null !== $module && null === $zone && array_key_first($entry['blocks']) === $block['key'] ? $this->pages->guide($module) : [],
            'stored' => $this->form->stored($record, SettingForm::own($fields)),
            'refusals' => null === $saved ? [] : StaleGuard::fields($saved),
            'values' => $this->form->values($fields, $request->request->all('value')),
            'inherited' => $this->form->inherited($fields, $zone),
            'block' => $this->form->block($fields),
            'place' => null === $zone && '' === $block['key'] ? $place : null,
        ], new Response(status: null === $saved ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
