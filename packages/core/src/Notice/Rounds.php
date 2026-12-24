<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Notice;

use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class Rounds
{
    private const int BATCH = 50;

    public function __construct(private QuietHours $quiet, private UserRepository $users, private EntityManagerInterface $em)
    {
    }

    /**
     * @param \Closure(): (list<int>|null)              $addressees
     * @param \Closure(list<User>): (list<Notice>|null) $tell
     *
     * @return array{sent: int, failed: int}|null
     */
    public function each(\Closure $addressees, \Closure $tell): ?array
    {
        $ids = $this->quiet->holds() ? null : $addressees();
        if (null === $ids) {
            return null;
        }

        $counts = ['sent' => 0, 'failed' => 0];
        foreach (array_chunk($ids, self::BATCH) as $batch) {
            $this->em->clear();
            $notices = $this->quiet->holds() ? null : $tell($this->users->findBy(['id' => $batch], ['id' => 'ASC']));
            if (null === $notices) {
                return null;
            }
            foreach ($notices as $notice) {
                ++$counts[Status::Failed === $notice->getStatus() ? 'failed' : 'sent'];
            }
        }

        return $counts;
    }
}
