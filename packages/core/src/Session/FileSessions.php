<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Session;

use Symfony\Component\HttpFoundation\Session\Storage\Handler\AbstractSessionHandler;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\SessionHandlerFactory;

use function Symfony\Component\Clock\now;

// ACMS-CORE-1388
final class FileSessions extends AbstractSessionHandler
{
    public const HANDLER = 'adzercms.session_handler';
    public const SCHEME = 'file://';
    private const NAME = 'sess_';
    private const WRITTEN = 'new_';
    private const ID = '/^[a-zA-Z0-9,-]+$/D';

    private ?string $stored = null;

    public function __construct(private readonly string $directory)
    {
    }

    public static function handler(string $dsn): \SessionHandlerInterface
    {
        return str_starts_with($dsn, self::SCHEME) ? new self(substr($dsn, \strlen(self::SCHEME))) : SessionHandlerFactory::createHandler($dsn);
    }

    public function updateTimestamp(#[\SensitiveParameter] string $sessionId, string $data): bool
    {
        $file = $this->file($sessionId);

        return parent::updateTimestamp($sessionId, $data) && (null === $file || !is_file($file) || touch($file));
    }

    public function close(): bool
    {
        return true;
    }

    public function gc(int $max_lifetime): int
    {
        $outdated = now()->getTimestamp() - $max_lifetime;
        $removed = 0;

        foreach (is_dir($this->directory) ? new \FilesystemIterator($this->directory) : [] as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile() && $file->getMTime() < $outdated) {
                $removed += (int) unlink($file->getPathname());
            }
        }

        return $removed;
    }

    protected function doRead(#[\SensitiveParameter] string $sessionId): string
    {
        $file = $this->file($sessionId);
        $data = null !== $file && is_file($file) ? (string) file_get_contents($file) : '';
        $this->stored = '' === $data ? null : $sessionId;

        return $data;
    }

    protected function doWrite(#[\SensitiveParameter] string $sessionId, string $data): bool
    {
        $file = $this->file($sessionId);

        if (null === $file) {
            return false;
        }

        if ($sessionId === $this->stored && !is_file($file)) {
            return true;
        }

        if (!is_dir($this->directory) && !mkdir($this->directory, 0o700, true) && !is_dir($this->directory)) {
            return false;
        }

        $written = tempnam($this->directory, self::WRITTEN);

        return false !== $written && false !== file_put_contents($written, $data) && rename($written, $file);
    }

    protected function doDestroy(#[\SensitiveParameter] string $sessionId): bool
    {
        $file = $this->file($sessionId);

        return null === $file || !is_file($file) || unlink($file);
    }

    private function file(string $sessionId): ?string
    {
        return 1 === preg_match(self::ID, $sessionId) ? $this->directory.'/'.self::NAME.$sessionId : null;
    }
}
