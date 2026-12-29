<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests;

use Symfony\Component\ErrorHandler\ErrorRenderer\HtmlErrorRenderer;
use Symfony\Component\ErrorHandler\Exception\FlattenException;

final class ErrorDigest extends HtmlErrorRenderer
{
    public const FRAMES = 20;
    private const HEADER_BYTES = 2000;

    public function render(\Throwable $exception): FlattenException
    {
        $told = [];
        for ($cause = $exception; null !== $cause; $cause = $cause->getPrevious()) {
            $frames = \array_slice(explode("\n", $cause->getTraceAsString()), 0, self::FRAMES);
            $told[] = \sprintf("%s: %s\n%s:%d\n%s", $cause::class, $cause->getMessage(), $cause->getFile(), $cause->getLine(), implode("\n", $frames));
        }

        return FlattenException::createFromThrowable($exception, null, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Debug-Exception' => rawurlencode(substr($exception->getMessage(), 0, self::HEADER_BYTES)),
            'X-Debug-Exception-File' => rawurlencode($exception->getFile()).':'.$exception->getLine(),
        ])->setAsString('<pre>'.htmlspecialchars(implode("\n\n", $told), \ENT_QUOTES | \ENT_SUBSTITUTE).'</pre>');
    }
}
