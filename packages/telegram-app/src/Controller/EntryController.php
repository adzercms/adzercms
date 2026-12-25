<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramApp\Controller;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Core\Account\Registration;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Login\ConnectedServices;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Security\Entry;
use AdzerCMS\Core\Seo\Unindexed;
use AdzerCMS\Core\Session\Embedded;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Intent;
use AdzerCMS\TelegramApp\InitData;
use AdzerCMS\TelegramApp\Launch;
use AdzerCMS\TelegramApp\Relay;
use AdzerCMS\TelegramApp\TelegramApp;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/telegram-app', defaults: [Unindexed::ROUTE => true])]
final class EntryController extends AbstractController
{
    public const ENTRY = 'telegram_app';
    public const OPEN = 'telegram_app_open';
    public const DATA = 'init_data';
    public const THEME = 'theme_params';

    private const PENDING = 'telegram_app.launch';

    public function __construct(
        private readonly InitData $data,
        private readonly Relay $relay,
        private readonly ConnectedServices $services,
        private readonly ConnectedServiceRepository $connected,
        private readonly Security $security,
        private readonly Entry $entry,
        private readonly Entries $entries,
        private readonly Intent $intent,
    ) {
    }

    #[Route('', name: self::ENTRY, methods: ['GET'])]
    public function entry(): Response
    {
        $this->offered();

        return $this->render('@TelegramApp/entry.html.twig', ['refused' => false]);
    }

    #[Route('', name: self::OPEN, defaults: [CsrfGuard::OWN => true], methods: ['POST'])]
    public function open(Request $request, #[CurrentUser] ?User $user): Response
    {
        $this->offered();
        if ($request->getSchemeAndHttpHost() !== $request->headers->get('Origin')) {
            throw new AccessDeniedHttpException('launch data of another site');
        }

        $raw = $request->request->getString(self::DATA);
        $launch = $this->data->launch($raw) ?? $this->relay->received($raw);
        if (null === $launch) {
            return $this->refused();
        }

        $away = $this->relay->away($launch, $request->request->getString(self::THEME));
        if (null !== $away) {
            return $this->redirect($away, Response::HTTP_SEE_OTHER);
        }

        Embedded::open($request, TelegramApp::SERVICE);
        $owner = $this->connected->profile(TelegramApp::SERVICE, $launch->profile->id)?->getUser();
        if (null === $owner) {
            $request->getSession()->set(self::PENDING, $launch);

            return $this->redirectToRoute('telegram_app_start');
        }

        return $owner === $user ? $this->redirect($this->entries->home()) : $this->enter($request, $user, $launch);
    }

    #[Route('/start', name: 'telegram_app_start', methods: ['GET'])]
    public function start(Request $request, Registration $registration): Response
    {
        $launch = $this->pending($request);

        return null === $launch ? $this->refused() : $this->render('@TelegramApp/start.html.twig', [
            'account' => $launch->profile->label(),
            'register' => $registration->offered(),
            'writable' => $launch->writable,
        ]);
    }

    #[Route('/register', name: 'telegram_app_register', methods: ['POST'])]
    public function register(Request $request, #[CurrentUser] ?User $user): Response
    {
        $launch = $this->pending($request);
        $request->getSession()->remove(self::PENDING);

        return null === $launch ? $this->refused() : $this->enter($request, $user, $launch);
    }

    #[Route('/link', name: 'telegram_app_link', methods: ['GET'])]
    #[IsGranted(Role::USER)]
    public function link(Request $request): Response
    {
        $launch = $this->pending($request);

        return null === $launch ? $this->refused() : $this->render('@TelegramApp/link.html.twig', [
            'account' => $launch->profile->label() ?? $launch->profile->id,
            'home' => $this->entries->home(),
        ]);
    }

    #[Route('/link', name: 'telegram_app_connect', methods: ['POST'])]
    #[IsGranted(Role::USER)]
    public function connect(Request $request, #[CurrentUser] User $user): Response
    {
        $launch = $this->pending($request);
        $request->getSession()->remove(self::PENDING);
        if (null === $launch) {
            return $this->refused();
        }

        $refusal = $this->services->link($user, TelegramApp::SERVICE, $launch->profile);
        null === $refusal
            ? $this->addFlash('success', t('core.login.connected', ['service' => $this->services->name(TelegramApp::SERVICE)]))
            : $this->addFlash('error', $refusal->reason);

        return $this->redirect($this->entries->home());
    }

    private function enter(Request $request, ?User $user, Launch $launch): Response
    {
        $entered = $this->services->enter(TelegramApp::SERVICE, $launch->profile);
        if ($entered instanceof Refusal) {
            $this->addFlash('error', $entered->reason);

            return $this->redirect($this->intent->detour($entered, $this->entries->url(CabinetEntry::Login) ?? $this->entries->site()));
        }

        if (null !== $user) {
            $this->security->logout(false);
            Embedded::open($request, TelegramApp::SERVICE);
        }

        return $this->entry->open($entered);
    }

    private function pending(Request $request): ?Launch
    {
        $launch = $request->getSession()->get(self::PENDING);

        return $launch instanceof Launch && $launch->fresh() ? $launch : null;
    }

    private function refused(): Response
    {
        return $this->render('@TelegramApp/entry.html.twig', ['refused' => true], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    private function offered(): void
    {
        if (null === $this->data->bot()) {
            throw $this->createNotFoundException();
        }
    }
}
