<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Contracts\Ui\Titled;
use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Entity\JournalEntry;
use AdzerCMS\Core\Entity\Setting;
use AdzerCMS\Core\Repository\JournalEntryRepository;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Site\RecordLanguages;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Core\Ui\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class JournalRows
{
    private const array MOMENTS = [Types::DATETIME_IMMUTABLE, Types::DATE_IMMUTABLE];

    public function __construct(
        private JournalEntryRepository $entries,
        private EntityManagerInterface $em,
        private UserRepository $users,
        private LoginNames $names,
        private Catalog $settings,
        #[Autowire(service: 'translator.default')]
        private TranslatorBagInterface $texts,
    ) {
    }

    /** @return array{table: Table, rows: list<JournalRow>, history: bool} */
    public function listing(Request $request, string $route): array
    {
        return $this->table($request, $route);
    }

    // ACMS-CORE-1377
    /**
     * @param class-string         $class
     * @param array<string, mixed> $sticky
     *
     * @return array{table: Table, rows: list<JournalRow>, history: bool}
     */
    public function history(string $class, int $id, Request $request, string $route, array $sticky): array
    {
        $kind = Subject::of(new \ReflectionClass($class))->declared->kind ?? throw new \LogicException(\sprintf('The journal keeps no edits of %s', $class));

        return $this->table($request, $route, $sticky, [$kind, $id]);
    }

    /**
     * @param array<string, mixed>    $sticky
     * @param array{string, int}|null $record
     *
     * @return array{table: Table, rows: list<JournalRow>, history: bool}
     */
    private function table(Request $request, string $route, array $sticky = [], ?array $record = null): array
    {
        $now = now();
        $period = Period::ledger($request, $now);
        $kinds = $this->kinds();
        $table = Table::of($request, $route, [
            Column::of('at', t('core.journal.column.at'), 'e.createdAt'),
            Column::of('user', t('core.journal.column.user'), 'e.actor')->aside(),
            ...null === $record ? [
                Column::of('kind', t('core.journal.column.kind'), 'e.kind')->aside(),
                Column::of('record', t('core.journal.column.record'), 'e.record'),
            ] : [],
            Column::of('field', t('core.journal.column.field'), 'e.field'),
            Column::of('was', t('core.journal.column.was'), 'e.was')->aside(),
            Column::of('became', t('core.journal.column.became'), 'e.became'),
        ], 'at', t('core.journal.empty'), false, filters: [
            Filter::search(),
            ...null === $record ? [
                Filter::select('kind', t('core.journal.column.kind'), array_map(static fn (string $kind): TranslatableInterface => t($kind), array_combine(array_keys($kinds), array_keys($kinds))))->on('e.kind'),
            ] : [],
            Filter::select('user', t('core.role.admin'), $this->names->ofMany($this->users->admins()))->on('e.user'),
            ...$period->filters($this->entries->firstYear($now), $now),
        ], sticky: $sticky);
        $fields = $this->settings->fields();

        return [
            'table' => $table,
            'rows' => array_map(fn (JournalEntry $entry): JournalRow => $this->row($entry, $kinds[$entry->getKind()] ?? null, $fields), $this->entries->page($table, $period, $record)),
            'history' => null !== $record,
        ];
    }

    /** @return array<string, array{Subject, ClassMetadata<object>}> */
    private function kinds(): array
    {
        $kinds = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            $subject = Subject::of($metadata->getReflectionClass());
            if (null !== $subject) {
                $kinds[$subject->declared->kind] = [$subject, $metadata];
            }
        }
        ksort($kinds);

        return $kinds;
    }

    /**
     * @param array{Subject, ClassMetadata<object>}|null $kind
     * @param array<string, Field>                       $settings
     */
    private function row(JournalEntry $entry, ?array $kind, array $settings): JournalRow
    {
        [$subject, $metadata] = $kind ?? [null, null];
        $field = $entry->getField();
        $setting = Setting::class === $metadata?->getName() ? $settings[$entry->getRecord()] ?? null : null;
        $shown = fn (?string $value): string|TranslatableInterface|\DateTimeImmutable|null => match (true) {
            null === $value, null === $field => null,
            $entry->isConcealed() => t('core.journal.concealed'),
            Type::Toggle === $setting?->type => Toggle::from($value)->label(),
            null !== $setting => $setting->choices()[$value] ?? $value,
            null === $metadata => $value,
            default => self::typed($metadata, $field, $value),
        };

        return new JournalRow(
            $entry,
            $setting->label ?? $entry->getRecord(),
            null === $field || null === $subject ? $field : $this->label($subject, $field),
            $shown($entry->getWas()),
            null === $field ? t(null === $entry->getBecame() ? 'core.journal.removed' : 'core.journal.created') : $shown($entry->getBecame()),
        );
    }

    private function label(Subject $subject, string $field): string|TranslatableInterface
    {
        [$language, $name] = RecordLanguages::named($field);
        $key = $subject->label($name);
        $label = $this->texts->getCatalogue()->has($key) ? t($key) : $name;

        return null === $language ? $label : t('core.journal.translation', ['field' => $label, 'language' => $language]);
    }

    /** @param ClassMetadata<object> $metadata */
    private static function typed(ClassMetadata $metadata, string $field, string $value): string|TranslatableInterface|\DateTimeImmutable
    {
        if (!$metadata->hasField($field)) {
            return $value;
        }

        $mapping = $metadata->getFieldMapping($field);
        $case = null === $mapping->enumType ? null : array_find($mapping->enumType::cases(), static fn (\BackedEnum $case): bool => (string) $case->value === $value);

        return match (true) {
            $case instanceof Titled => $case->label(),
            Types::BOOLEAN === $mapping->type => Toggle::from($value)->label(),
            \in_array($mapping->type, self::MOMENTS, true) => new \DateTimeImmutable($value),
            ActType::NAME === $mapping->type => Act::from($value)->label(),
            default => $value,
        };
    }
}
