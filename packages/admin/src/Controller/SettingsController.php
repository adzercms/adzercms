<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Admin\SettingForm;
use AdzerCMS\Admin\SettingPages;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Notice\Channels;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Fragment as Ui;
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
    private const ZONE = 'zone';

    public function __construct(
        private readonly Catalog $catalog,
        private readonly SettingPages $pages,
        private readonly SettingForm $form,
        private readonly Channels $channels,
        private readonly Hosts $hosts,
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

    #[Route('/modules/{key}', name: SettingPages::MODULE_ROUTE, methods: ['GET', 'POST'])]
    public function module(string $key, Request $request): Response
    {
        $fields = $this->catalog->modules()[$key] ?? throw $this->createNotFoundException();
        $title = $this->pages->title($key) ?? throw $this->createNotFoundException();

        return $this->page($request, $fields, $title, $this->pages->guide($key), $this->pages->menu(null, $key), SettingPages::MODULE_ROUTE, ['key' => $key], Fragment::ADMIN_SETTINGS_MODULE.$key);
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
    private function page(Request $request, array $fields, TranslatableInterface $label, array $guide, array $menu, string $route, array $params, string $place): Response
    {
        $zone = $request->query->getString(self::ZONE);
        $zones = $this->zones($fields, $route, $params, $zone);
        $record = $place;
        if ('' !== $zone) {
            if (!\in_array($zone, array_column($zones, 'zone'), true)) {
                throw $this->createNotFoundException();
            }
            $fields = Catalog::at($fields, $zone);
            $params[self::ZONE] = $zone;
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
            'zones' => $zones,
            'guide' => '' === $zone ? $guide : [],
            'stored' => $this->form->stored($record, SettingForm::own($fields)),
            'refusals' => null === $saved ? [] : StaleGuard::fields($saved),
            'values' => $this->form->values($fields, $request->request->all('value')),
            'inherited' => $this->form->inherited($fields),
            'sections' => $this->form->sections($fields),
            'place' => '' === $zone ? $place : null,
        ], new Response(status: null === $saved ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /**
     * @param list<Field>           $fields
     * @param array<string, string> $params
     *
     * @return list<array{zone: string, label: string, href: string, active: bool}>
     */
    private function zones(array $fields, string $route, array $params, string $current): array
    {
        $zones = $this->hosts->zones();
        if ([] === $zones || !array_any($fields, static fn (Field $field): bool => $field->zoned)) {
            return [];
        }

        return array_map(fn (string $zone): array => [
            'zone' => $zone,
            'label' => $this->hosts->name($zone),
            'href' => $this->generateUrl($route, '' === $zone ? $params : $params + [self::ZONE => $zone]),
            'active' => $zone === $current,
        ], ['', ...$zones]);
    }
}
