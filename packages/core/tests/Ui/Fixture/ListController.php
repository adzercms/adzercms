<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui\Fixture;

use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Core\Ui\Table;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

use function Symfony\Component\Translation\t;

#[AsController]
final class ListController
{
    public const ROWS = [['id' => 7, 'name' => 'Alpha', 'group' => 'g'], ['id' => 8, 'name' => 'Beta', 'group' => 'g']];

    private const PAGE = <<<'TWIG'
        {% embed '@Theme/_table.html.twig' %}
            {% block row %}
                <tr>{% include '@Theme/_row_handle.html.twig' with {id: row.id, group: row.group} %}<td>{{ row.name }}</td></tr>
            {% endblock %}
        {% endembed %}
        TWIG;

    public const CREATE = '/fixture/list/new';
    public const REFUSAL = 'core.form.stale';

    private const HEADED = <<<'TWIG'
        {% embed '@Theme/_table.html.twig' %}
            {% block row %}<tr><td>{{ row.name }}</td></tr>{% endblock %}
        {% endembed %}
        TWIG;

    #[Route('/fixture/list', name: 'fixture_list', methods: ['GET'])]
    public function list(Request $request, Environment $twig): Response
    {
        $table = Table::of($request, 'fixture_list', [Column::of('name', t('core.menu.record'), 'name')], 'name', order: Order::of('fixture_list_order', 'position'));

        return new Response($twig->createTemplate(self::PAGE)->render(['table' => $table, 'rows' => self::ROWS]));
    }

    private const PAGED = <<<'TWIG'
        {% extends '@Theme/panel.html.twig' %}
        {% block title %}{{ 'core.menu.record'|trans }}{% endblock %}
        {% block page %}
        {% embed '@Theme/_table.html.twig' %}
            {% block row %}<tr><td>{{ row.name }}</td></tr>{% endblock %}
        {% endembed %}
        {% endblock %}
        TWIG;

    #[Route('/fixture/list/headed', name: 'fixture_list_headed', methods: ['GET'])]
    public function headed(Request $request, Environment $twig): Response
    {
        return $this->creating($request, $twig, 'fixture_list_headed', self::HEADED, ['heading' => 'core.menu.record']);
    }

    #[Route('/fixture/list/paged', name: 'fixture_list_paged', methods: ['GET'])]
    public function paged(Request $request, Environment $twig): Response
    {
        return $this->creating($request, $twig, 'fixture_list_paged', self::PAGED, []);
    }

    private const TOOLED = <<<'TWIG'
        {% extends '@Theme/panel.html.twig' %}
        {% block title %}{{ 'core.menu.record'|trans }}{% endblock %}
        {% block page %}
        {% embed '@Theme/_table.html.twig' %}
            {% block row %}<tr>{% include '@Theme/_row_pick.html.twig' with {id: row.id} %}<td>{{ row.name }}</td><td>{% include '@Theme/_actions.html.twig' with {actions: [{route: 'fixture_list', params: {}, label: 'core.action.edit', act: 'edit'}]} only %}</td></tr>{% endblock %}
        {% endembed %}
        {% endblock %}
        TWIG;

    #[Route('/fixture/list/tooled', name: 'fixture_list_tooled', methods: ['GET'])]
    public function tooled(Request $request, Environment $twig): Response
    {
        return $this->creating($request, $twig, 'fixture_list_tooled', self::TOOLED, ['tools' => ['action' => self::CREATE, 'items' => [
            ['act' => 'edit', 'label' => 'core.action.edit', 'icon' => 'edit'],
            ['act' => 'remove', 'label' => 'core.action.drop', 'icon' => 'drop', 'many' => true, 'confirm' => 'core.action.drop'],
            ['act' => 'group', 'label' => 'core.menu.record', 'icon' => 'folder', 'items' => [
                ['act' => 'open', 'label' => 'core.menu.record', 'icon' => 'file', 'named' => true, 'hint' => 'core.action.edit'],
            ]],
            ['href' => '/fixture/list', 'label' => 'core.menu.record', 'icon' => 'file'],
        ]]]);
    }

    private const LINKED = <<<'TWIG'
        {% extends '@Theme/panel.html.twig' %}
        {% block title %}{{ 'core.menu.record'|trans }}{% endblock %}
        {% block page %}
        {% embed '@Theme/_table.html.twig' %}
            {% block row %}<tr>{% if tools %}{% include '@Theme/_row_pick.html.twig' with {id: row.id} %}{% endif %}<td>{{ row.name }}</td></tr>{% endblock %}
        {% endembed %}
        {% endblock %}
        TWIG;

    #[Route('/fixture/list/linked', name: 'fixture_list_linked', methods: ['GET'])]
    public function linked(Request $request, Environment $twig): Response
    {
        return $this->creating($request, $twig, 'fixture_list_linked', self::LINKED, ['tools' => ['items' => [
            ['href' => '/fixture/list', 'label' => 'core.menu.record', 'icon' => 'file'],
            ['dialog' => self::CREATE, 'label' => 'core.menu.record', 'icon' => 'file'],
        ]]]);
    }

    public const KIND = 'core.menu.record';
    public const KINDS = [['href' => self::CREATE, 'label' => 'core.action.edit'], ['href' => self::CREATE.'/other', 'label' => 'core.action.drop']];

    #[Route('/fixture/list/kinds', name: 'fixture_list_kinds', methods: ['GET'])]
    public function kinds(Request $request, Environment $twig): Response
    {
        return $this->creating($request, $twig, 'fixture_list_kinds', self::PAGED, ['creation_menu' => self::KIND], self::KINDS);
    }

    /**
     * @param array<string, mixed>        $context
     * @param list<array<string, string>> $creation
     */
    private function creating(Request $request, Environment $twig, string $route, string $template, array $context, array $creation = [['href' => self::CREATE, 'label' => 'core.menu.record']]): Response
    {
        $table = Table::of($request, $route, [Column::of('name', t('core.menu.record'), 'name')], 'name',
            creation: $creation,
            refusal: $request->query->has('refused') ? t(self::REFUSAL) : null);

        return new Response($twig->createTemplate($template)->render($context + [
            'table' => $table,
            'rows' => $request->query->count() > 0 ? [] : self::ROWS,
        ]));
    }

    #[Route('/fixture/list/order', name: 'fixture_list_order', methods: ['POST'])]
    public function order(): Response
    {
        return new Response('', Response::HTTP_NO_CONTENT);
    }
}
