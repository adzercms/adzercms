<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Controller;

use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Ui\PublicForm;
use AdzerCMS\Mobile\Entity\Token;
use AdzerCMS\Mobile\Push;
use AdzerCMS\Mobile\Repository\TokenRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Clock\now;

#[AsController]
final readonly class TokenController
{
    public const FIELD = 'token';

    public function __construct(
        private Push $push,
        private PublicForm $form,
        private TokenRepository $tokens,
    ) {
    }

    #[Route('/api/mobile/token', name: 'mobile_token', methods: ['POST'], defaults: [CsrfGuard::OWN => true])]
    public function keep(Request $request): Response
    {
        $token = $request->getPayload()->getString(self::FIELD);
        if (\strlen($token) > Token::LENGTH || true !== $this->push->delivery()?->accepts($token)) {
            return new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (null !== $this->form->often(self::class, (string) $request->getClientIp())) {
            return new Response(null, Response::HTTP_TOO_MANY_REQUESTS);
        }

        $this->tokens->keep($token, now());

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
