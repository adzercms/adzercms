<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Contracts\Ui\PageEditor;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Tests\Container;
use AdzerCMS\Core\Ui\Menus;
use AdzerCMS\Core\Ui\SitePanel;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class SitePanelTest extends KernelTestCase
{
    use Container;

    #[Group('ACMS-UI-0233')]
    public function testErrorPageHasNoRecordToEdit(): void
    {
        $editor = new class implements PageEditor {
            public function address(string $route, array $parameters): string
            {
                return '/admin/'.$route.'/'.$parameters['id'];
            }
        };
        $administrator = self::createStub(AuthorizationCheckerInterface::class);
        $administrator->method('isGranted')->willReturn(true);
        $requests = new RequestStack();
        $panel = new SitePanel([$editor], new Menus([], [], $requests, self::service(Settings::class)), $requests, $administrator);

        $requests->push(new Request(attributes: [Hosts::ROLE => Hosts::SITE, '_route' => 'product', '_route_params' => ['id' => '7']]));
        self::assertSame('/admin/product/7', $panel->shown()['edit'] ?? null);

        $requests->push(new Request());
        self::assertSame(['edit' => null, 'sections' => [], 'hidden' => false], $panel->shown());
    }
}
