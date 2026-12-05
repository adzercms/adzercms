<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Tests;

use AdzerCMS\Mobile\Entity\Token;
use AdzerCMS\Mobile\Repository\TokenRepository;

trait Tokens
{
    /** @return array<string, array{?string, ?string}> */
    private function tokens(): array
    {
        $this->em->clear();
        $tokens = [];
        foreach (self::service(TokenRepository::class)->findBy([], ['id' => 'ASC']) as $token) {
            $tokens[$token->getToken()] = [$token->getReceipt(), $token->getSent()?->format('Y-m-d H:i:s')];
        }

        return $tokens;
    }

    private function token(string $token): int
    {
        $kept = self::service(TokenRepository::class)->findOneBy(['token' => $token]);

        return $kept instanceof Token ? (int) $kept->getId() : self::fail(\sprintf('the token %s is not kept', $token));
    }
}
