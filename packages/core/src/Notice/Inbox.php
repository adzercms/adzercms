<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Notice;

use AdzerCMS\Core\Entity\CabinetNotice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\CabinetNoticeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Clock\now;

final class Inbox implements ResetInterface
{
    /** @var array<int, int> */
    private array $unread = [];

    public function __construct(private readonly CabinetNoticeRepository $notices, private readonly EntityManagerInterface $em)
    {
    }

    #[AsTwigFunction('unread_notices')]
    public function unread(User $user): int
    {
        return $this->unread[(int) $user->getId()] ??= $this->notices->count(['user' => $user, 'readAt' => null]);
    }

    /**
     * @param list<string> $keys
     *
     * @return list<string>
     */
    public function held(array $keys): array
    {
        return $this->notices->known($keys);
    }

    /** @param list<CabinetNotice> $notices */
    public function put(array $notices): void
    {
        foreach ($notices as $notice) {
            $this->em->persist($notice);
        }
        $this->em->flush();
        $this->reset();
    }

    public function read(CabinetNotice $notice): void
    {
        $notice->read(now());
        $this->em->flush();
        $this->reset();
    }

    public function readAll(User $user): void
    {
        $this->notices->readAll($user, now());
        $this->reset();
    }

    public function reset(): void
    {
        $this->unread = [];
    }
}
