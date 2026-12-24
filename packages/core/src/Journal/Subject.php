<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use AdzerCMS\Contracts\Journal\Concealed;
use AdzerCMS\Contracts\Journal\Journaled;
use AdzerCMS\Contracts\Journal\Observed;

final readonly class Subject
{
    /**
     * @param list<string> $observed
     * @param list<string> $concealed
     */
    private function __construct(public Journaled $declared, private array $observed, private array $concealed)
    {
    }

    /** @param \ReflectionClass<covariant object> $class */
    public static function of(\ReflectionClass $class): ?self
    {
        $declared = ($class->getAttributes(Journaled::class)[0] ?? null)?->newInstance();

        return null === $declared ? null : new self($declared, self::marked($class, Observed::class), self::marked($class, Concealed::class));
    }

    public function label(string $field): string
    {
        return $this->declared->labels[$field] ?? $this->declared->kind.'.'.$field;
    }

    public function observes(string $field): bool
    {
        return \in_array($field, $this->observed, true);
    }

    public function conceals(string $field): bool
    {
        return \in_array($field, $this->concealed, true);
    }

    /**
     * @param \ReflectionClass<covariant object> $class
     * @param class-string                       $mark
     *
     * @return list<string>
     */
    private static function marked(\ReflectionClass $class, string $mark): array
    {
        return array_values(array_map(
            static fn (\ReflectionProperty $property): string => $property->getName(),
            array_filter($class->getProperties(), static fn (\ReflectionProperty $property): bool => [] !== $property->getAttributes($mark)),
        ));
    }
}
