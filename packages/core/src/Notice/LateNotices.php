<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Notice;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;

#[AsEventListener(event: KernelEvents::TERMINATE, method: 'release')]
#[AsEventListener(event: ConsoleEvents::TERMINATE, method: 'release')]
final class LateNotices implements ResetInterface
{
    /** @var list<\Closure(): void> */
    private array $held = [];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @template T of object
     *
     * @param non-empty-list<T>                 $records
     * @param \Closure(non-empty-list<T>): void $notify
     */
    public function about(array $records, \Closure $notify): void
    {
        $this->held[] = function () use ($records, $notify): void {
            $stored = $this->stored($records);
            if ([] !== $stored) {
                $notify($stored);
            }
        };
    }

    public function release(): void
    {
        $held = $this->held;
        $this->held = [];
        foreach ($held as $notice) {
            $notice();
        }
    }

    public function reset(): void
    {
        $this->held = [];
    }

    /**
     * @template T of object
     *
     * @param non-empty-list<T> $records
     *
     * @return list<T>
     */
    private function stored(array $records): array
    {
        $class = $this->em->getClassMetadata($records[0]::class);
        $key = $class->getSingleIdentifierFieldName();
        $ids = array_filter(array_map(static fn (object $record): mixed => $class->getFieldValue($record, $key), $records));

        return $this->em->getRepository($records[0]::class)->findBy([$key => $ids], [$key => 'ASC']);
    }
}
