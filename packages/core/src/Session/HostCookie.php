<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Session;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Storage\SessionStorageFactoryInterface;
use Symfony\Component\HttpFoundation\Session\Storage\SessionStorageInterface;

#[AsDecorator('session.storage.factory')]
final readonly class HostCookie implements SessionStorageFactoryInterface
{
    private const PREFIX = '__Host-';

    public function __construct(#[AutowireDecorated] private SessionStorageFactoryInterface $storages)
    {
    }

    public function createStorage(?Request $request): SessionStorageInterface
    {
        $storage = $this->storages->createStorage($request);
        if (true === $request?->isSecure()) {
            $storage->setName(self::PREFIX.$storage->getName());
        }

        return $storage;
    }
}
