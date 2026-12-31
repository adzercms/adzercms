<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Contracts\Ui\Tabs;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PriorityTaggedServiceTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

// ACMS-CORE-1401
final class OwnersPass implements CompilerPassInterface
{
    use PriorityTaggedServiceTrait;

    private const PLACES = [
        PageTabs::class => [Tabs::class, 'page'],
        Fragments::class => [Fragment::class, 'place'],
    ];

    public function process(ContainerBuilder $container): void
    {
        foreach (self::PLACES as $registry => [$contract, $method]) {
            $owners = [];
            foreach ($this->findAndSortTaggedServices($contract, $container) as $owner) {
                $owners[] = [$owner, self::place($container, (string) $owner, $method)];
            }

            $at = static fn (?string $place): IteratorArgument => new IteratorArgument(array_column(
                array_filter($owners, static fn (array $entry): bool => null === $entry[1] || $place === $entry[1]),
                0,
            ));
            $places = array_unique(array_filter(array_column($owners, 1), is_string(...)));
            $container->getDefinition($registry)->setArgument(
                '$owners',
                new Definition(Owners::class, [array_combine($places, array_map($at, $places)), $at(null)]),
            );
        }
    }

    private static function place(ContainerBuilder $container, string $owner, string $method): ?string
    {
        $class = $container->getReflectionClass($container->getParameterBag()->resolveValue($container->getDefinition($owner)->getClass()));
        if (null === $class || !$class->isInstantiable()) {
            return null;
        }

        try {
            $place = $class->getMethod($method)->invoke($class->newLazyGhost(static fn (): never => throw new \LogicException()));
        } catch (\LogicException) {
            return null;
        }

        return \is_string($place) ? $place : null;
    }
}
