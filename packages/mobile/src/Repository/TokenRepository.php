<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Repository;

use AdzerCMS\Mobile\Entity\Token;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Token> */
class TokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Token::class);
    }

    public function keep(string $token, \DateTimeImmutable $moment): void
    {
        $kept = $this->findOneBy(['token' => $token]);
        if (null === $kept) {
            $this->getEntityManager()->persist(new Token($token, $moment));
        } else {
            $kept->see($moment);
        }

        try {
            $this->getEntityManager()->flush();
        } catch (UniqueConstraintViolationException) {
            return;
        }
    }
}
