<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Place;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Toast;
use AdzerCMS\Shop\Controller\StorefrontController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class Marks
{
    public const string FIELD = 'marked';

    public function __construct(
        private Entries $entries,
        private Toast $toast,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public static function asked(Request $request): bool
    {
        return $request->request->getBoolean(self::FIELD);
    }

    /** @param list<int> $products */
    public function marked(Request $request, array $products): Response
    {
        return $request->isXmlHttpRequest() ? new JsonResponse($products) : self::go($this->back($request));
    }

    public function refused(Request $request, Refusal $refusal): Response
    {
        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['refusal' => $refusal->reason->trans($this->translator)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->toast->show('error', $refusal->reason);

        return self::go($this->back($request));
    }

    public function guest(Request $request, ?string $back = null): Response
    {
        $login = (string) $this->entries->url(CabinetEntry::Login, [Back::FIELD => $back ?? $this->back($request)]);

        return $request->isXmlHttpRequest() ? new JsonResponse(['login' => $login], Response::HTTP_UNAUTHORIZED) : self::go($login);
    }

    private function back(Request $request): string
    {
        return Back::of($request, $this->urls->generate(StorefrontController::PAGE));
    }

    private static function go(string $url): RedirectResponse
    {
        return new RedirectResponse($url, Response::HTTP_SEE_OTHER);
    }
}
