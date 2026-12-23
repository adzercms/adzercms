<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class TranslationEditor
{
    public function __construct(private ?TranslationScope $scope = null)
    {
    }

    /** @return array{label: TranslatableInterface, route?: string, parameters?: array<string, string|int>}|array{}|null */
    public function select(string $domain, string $message, string $source, ?string $stored): ?array
    {
        if (null === $this->scope) {
            return [];
        }

        if (!$this->accepts($source) || (null !== $stored && !$this->accepts($stored))) {
            return null;
        }

        return $this->scope->place($domain, $message);
    }

    public function accepts(string $text): bool
    {
        return null === $this->scope || 0 === preg_match("/(?:''|'[{}](?:[^']|'')*+'?)(*SKIP)(*F)|[{]/", $text);
    }
}
