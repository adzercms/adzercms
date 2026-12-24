<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Controller;

use AdzerCMS\Contracts\Notice\BotEvents;
use AdzerCMS\Contracts\Notice\BotListener;
use AdzerCMS\Core\Notice\Channels;
use AdzerCMS\Core\Notice\Letter;
use AdzerCMS\Core\Notice\Undelivered;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Setting\Language;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class WebhookController
{
    /** @param iterable<BotListener> $listeners */
    public function __construct(
        private Channels $channels,
        #[AutowireIterator(BotListener::class)]
        private iterable $listeners,
        private TranslatorInterface $translator,
        private ConnectedServiceRepository $services,
        private Language $language,
    ) {
    }

    #[Route('/webhook/bot/{bot}', name: 'core_webhook_bot', defaults: [CsrfGuard::OWN => true], methods: ['POST'])]
    public function __invoke(Request $request, string $bot): Response
    {
        $channel = $this->channels->bot($bot);
        $gateway = $channel?->gateway;
        if (null === $channel || !$gateway instanceof BotEvents) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }
        if (!$gateway->authentic($request, $this->channels->webhookSecret($bot))) {
            return new Response('', Response::HTTP_FORBIDDEN);
        }

        $update = json_decode($request->getContent(), true);
        $message = $gateway->incoming(\is_array($update) ? $update : []);
        if (null === $message) {
            return new Response('');
        }

        foreach ($this->listeners as $listener) {
            $answer = $listener->heard($bot, $gateway->service(), $message);
            if (null !== $answer) {
                $user = $this->services->profile($gateway->service(), $message->sender)?->getUser();
                $text = $this->language->speak($user, fn (): string => $answer->trans($this->translator));
                try {
                    $channel->send($message->sender, new Letter('', $text, ''));
                } catch (Undelivered) {
                    return new Response('');
                }
                break;
            }
        }

        return new Response('');
    }
}
