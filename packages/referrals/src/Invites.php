<?php

declare(strict_types=1);

namespace AdzerCMS\Referrals;

use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Referrals\Entity\Invite;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\UrlHelper;

final readonly class Invites
{
    public const string QUERY = 'ref';

    public function __construct(private EntityManagerInterface $em, private Entries $entries, private UrlHelper $urls)
    {
    }

    public function link(User $user): ?string
    {
        $query = [self::QUERY => $this->code($user)];

        return $this->entries->shared()
            ? $this->urls->getAbsoluteUrl($this->entries->site()).'?'.http_build_query($query)
            : $this->entries->url(CabinetEntry::Register, $query, true);
    }

    public function owner(string $code): ?User
    {
        $user = $this->em->getRepository(Invite::class)->findOneBy(['code' => $code])?->getUser();

        return Status::Archived === $user?->getStatus() ? null : $user;
    }

    public function inviter(User $user): ?User
    {
        return $this->em->find(Invite::class, $user->getId())?->getInviter();
    }

    public function bind(User $user, User $inviter): void
    {
        $this->em->persist(new Invite($user, $inviter));
        $this->em->flush();
    }

    public function count(User $inviter): int
    {
        return (int) $this->invited($inviter)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();
    }

    /** @return list<User> */
    public function page(User $inviter, Table $table): array
    {
        $invited = $this->invited($inviter);

        return $table->search($invited, 'u.firstName', 'u.lastName')->apply($invited)->paginate($invited->getQuery());
    }

    private function code(User $user): string
    {
        $invite = $this->em->find(Invite::class, $user->getId()) ?? $this->em->wrapInTransaction(function () use ($user): Invite {
            $this->em->lock($user, LockMode::PESSIMISTIC_WRITE);
            $invite = $this->em->find(Invite::class, $user->getId()) ?? new Invite($user);
            $this->em->persist($invite);

            return $invite;
        });

        return $invite->getCode();
    }

    private function invited(User $inviter): QueryBuilder
    {
        return $this->em->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->join(Invite::class, 'i', Join::WITH, 'i.user = u')
            ->where('i.inviter = :inviter')
            ->setParameter('inviter', $inviter);
    }
}
