<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Text;

use AdzerCMS\Contracts\Setting\Type;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class FieldText implements \Stringable
{
    private const TYPES = [Type::Text, Type::Lines, Type::Markup];

    private function __construct(
        private string $text,
        public string $path,
        public Type $type,
    ) {
    }

    public static function of(string $text, string $path, Type $type): self|string
    {
        return '' !== $text && \in_array($type, self::TYPES, true) ? new self($text, $path, $type) : $text;
    }

    public function __toString(): string
    {
        return $this->text;
    }
}
