<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Admin\MenuEditor;
use AdzerCMS\Admin\MenuItems;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Fragment;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[IsGranted(Role::ADMIN)]
final class MenuController extends AbstractController
{
    public function __construct(private readonly MenuEditor $editor)
    {
    }

    #[Route('/admin/settings/menu/{area}/{route}', name: 'admin_setting_menu_item', methods: ['GET', 'POST'])]
    public function item(Area $area, string $route, Request $request): Response
    {
        $item = $this->editor->item($area, $route) ?? throw $this->createNotFoundException();
        $entered = $request->request->all(MenuEditor::NAME);
        $icon = $request->request->getString(MenuEditor::ICON);
        $posted = $request->isMethod('POST');
        $refusals = $posted ? $this->editor->save($item, $icon, $entered) : [];

        if ($posted && [] === $refusals) {
            $this->addFlash('success', t('admin.settings.saved'));

            return Fragment::go(Back::of($request, $this->generateUrl('admin_settings', ['page' => MenuItems::PAGE->value])));
        }

        return $this->render('@Admin/admin/_menu_item.html.twig', [
            'area' => $area->value,
            'item' => $item,
            'icon' => $posted ? $icon : $this->editor->icon($item),
            'opened' => $this->editor->opened($item),
            'names' => $this->editor->names($item),
            'entered' => $entered,
            'refusals' => $refusals,
        ]);
    }
}
