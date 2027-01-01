<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ControllerReference;
use Symfony\Component\HttpKernel\Fragment\InlineFragmentRenderer;

// ACMS-UI-0197
#[AutoconfigureTag('kernel.fragment_renderer', ['alias' => self::NAME])]
final class PageDialog extends InlineFragmentRenderer
{
    private const string NAME = 'dialog';

    #[\Override]
    public function getName(): string
    {
        return self::NAME;
    }

    /** @param array<string, mixed> $options */
    #[\Override]
    public function render(string|ControllerReference $uri, Request $request, array $options = []): Response
    {
        return parent::render($uri, $request, ['ignore_errors' => true] + $options);
    }

    #[\Override]
    protected function createSubRequest(string $uri, Request $request): Request
    {
        $query = $request->query->all();
        unset($query[Table::RECORD]);

        $dialog = parent::createSubRequest($uri, $request);
        $dialog->headers->set('HX-Request', 'true');
        $dialog->headers->set('HX-Current-URL', $request->getPathInfo().([] === $query ? '' : '?'.http_build_query($query)));

        return $dialog;
    }
}
