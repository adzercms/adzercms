<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Contracts\Ui\Badge;
use AdzerCMS\Contracts\Ui\Badged;
use AdzerCMS\Core\Setting\Images;
use AdzerCMS\Core\Setting\Keychain;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Setting\Values;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\Stored;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final class SettingForm
{
    private const DROPPED = [Type::Image, Type::Photo, Type::Container, Type::Palette, Type::Secret];

    /** @var list<TranslatableInterface> */
    private array $faults = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly Images $images,
        private readonly Keychain $keychain,
        private readonly EntityManagerInterface $em,
        private readonly GuardedSave $saves,
        private readonly Zones $zones,
    ) {
    }

    /** @return list<TranslatableInterface> */
    public function faults(): array
    {
        return $this->faults;
    }

    /**
     * @param list<Field>           $fields
     * @param array<string, string> $params
     */
    public function save(string $record, array $fields, Request $request, string $route, array $params): bool|Refusal
    {
        $own = self::own($fields);

        return $this->saves->named($record, fn (): Stored => $this->current($record, $own), fn (): bool => $this->write($own, $request), $route, $params);
    }

    /**
     * @param list<Field>          $fields
     * @param array<string, mixed> $values
     */
    public function keep(string $record, array $fields, array $values): bool|Refusal
    {
        return $this->saves->named($record, fn (): Stored => $this->current($record, $fields), function () use ($fields, $values): bool {
            $this->faults = [];
            foreach ($fields as $field) {
                $value = $values[$field->name] ?? null;
                $this->store($field, \is_string($value) ? $value : null);
            }

            return [] === $this->faults;
        });
    }

    /** @param list<Field> $fields */
    public function stored(string $record, array $fields): Stored
    {
        $values = [];
        foreach ($fields as $field) {
            $values[$field->name] = [$this->settings->get($field->name), $field->type->picture() ? $this->images->version($field) : null];
        }

        return new Stored($record, $values);
    }

    /** @param list<Field> $fields */
    private function current(string $record, array $fields): Stored
    {
        $this->settings->reset();

        return $this->stored($record, $fields);
    }

    /** @param list<Field> $fields */
    private function write(array $fields, Request $request): bool
    {
        $this->faults = [];
        $dropped = $request->request->all('drop');
        $values = $request->request->all('value');
        $passwords = $request->request->all('pass');
        $files = $request->files->all('value');

        foreach ($fields as $field) {
            if (isset($dropped[$field->name])) {
                match ($field->type) {
                    Type::Image, Type::Photo => $this->images->clear($field),
                    Type::Container => $this->keychain->clear($field),
                    default => $this->settings->clear($field),
                };

                continue;
            }

            if (!$field->type->picture() && Type::Container !== $field->type) {
                $this->store($field, Values::posted($field, $values[$field->name] ?? null));

                continue;
            }

            $upload = $files[$field->name] ?? null;
            if (!$upload instanceof UploadedFile || !$upload->isValid()) {
                continue;
            }

            $password = $passwords[$field->name] ?? '';
            $refusal = $field->type->picture()
                ? $this->images->store($field, $upload)
                : $this->keychain->store($field, $upload, \is_string($password) ? $password : '');
            if (null !== $refusal) {
                $this->faults[] = $refusal->reason;
            }
        }

        return [] === $this->faults;
    }

    private function store(Field $field, ?string $value): void
    {
        if (Type::Toggle === $field->type && null === $field->main && Toggle::Off->value === $value && '' === $this->settings->get($field->name)) {
            return;
        }

        $refusal = null === $value ? null : $this->settings->save($field, $value);
        if (null !== $refusal) {
            $this->faults[] = $refusal->reason;
        }
    }

    /**
     * @param list<Field> $fields
     *
     * @return list<array{section: ?TranslatableInterface, fields: list<Field>, credentials: array<string, Badged>, stored: list<string>}>
     */
    public function sections(array $fields): array
    {
        $labels = [null];
        $grouped = [[]];
        $credentials = [[]];
        $stored = [[]];
        $carded = self::carded($fields);

        foreach ($fields as $field) {
            $at = array_search($field->section, $labels, false);
            if (false === $at) {
                $labels[] = $field->section;
                $at = array_key_last($labels);
                $grouped[$at] = [];
                $credentials[$at] = [];
                $stored[$at] = [];
            }

            if (!\in_array($field->name, $carded, true)) {
                $grouped[$at][] = $field;
                if (\in_array($field->type, self::DROPPED, true) && '' !== $this->settings->get($field->name)) {
                    $stored[$at][] = $field->name;
                }
            } elseif (null !== $field->group && !isset($credentials[$at][$field->group])) {
                $credentials[$at][$field->group] = $this->filled(self::group($fields, $field->group))
                    ? Badge::good(t('admin.setting.set'))
                    : Badge::idle(t('admin.setting.unset'));
            }
        }

        return array_values(array_filter(array_map(
            static fn (?TranslatableInterface $section, array $fields, array $badges, array $kept): array => ['section' => $section, 'fields' => $fields, 'credentials' => $badges, 'stored' => $kept],
            $labels,
            $grouped,
            $credentials,
            $stored,
        ), static fn (array $section): bool => [] !== $section['fields'] || [] !== $section['credentials']));
    }

    /**
     * @param list<Field>          $fields
     * @param array<string, mixed> $entered
     *
     * @return array<string, string|list<array<string, string>>>
     */
    public function values(array $fields, array $entered = []): array
    {
        $values = [];
        foreach ($fields as $field) {
            $values[$field->name] = Values::form($field, Type::Secret === $field->type ? '' : Values::posted($field, $entered[$field->name] ?? null) ?? $this->settings->get($field->name));
        }

        return $values;
    }

    /**
     * @param list<Field> $fields
     *
     * @return array<string, string|TranslatableInterface|list<array<string, string>>>
     */
    public function inherited(array $fields, ?string $zone): array
    {
        $inherited = [];
        foreach ($fields as $field) {
            if (null !== $field->main) {
                $main = $this->settings->get($field->main->name);
                $value = $this->zones->within($zone, static fn (): string => $field->inherited($main));
                $inherited[$field->name] = match ($field->type) {
                    Type::Toggle => (Toggle::tryFrom($value) ?? Toggle::Off)->label(),
                    Type::Choice => $field->choices()[$value] ?? '',
                    Type::Rows => Values::entries($field, $value),
                    default => $value,
                };
            }
        }

        return $inherited;
    }

    /** @param list<Field> $fields */
    public function filled(array $fields): bool
    {
        foreach ($fields as $field) {
            if ('' !== $this->settings->get($field->name)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<Field> $fields */
    public function clear(array $fields): void
    {
        foreach ($fields as $field) {
            $this->settings->clear($field);
        }
        $this->em->flush();
    }

    /**
     * @param list<Field> $fields
     *
     * @return list<Field>
     */
    public static function own(array $fields): array
    {
        $carded = self::carded($fields);

        return array_values(array_filter($fields, static fn (Field $field): bool => !\in_array($field->name, $carded, true)));
    }

    /**
     * @param list<Field> $fields
     *
     * @return list<Field>
     */
    private static function group(array $fields, string $group): array
    {
        return array_values(array_filter($fields, static fn (Field $field): bool => $group === $field->group));
    }

    /**
     * @param list<Field> $fields
     *
     * @return list<string>
     */
    private static function carded(array $fields): array
    {
        $names = [];

        foreach ($fields as $field) {
            if (null === $field->group) {
                continue;
            }
            $group = self::group($fields, $field->group);
            if ([] !== array_filter($group, static fn (Field $member): bool => Type::Secret === $member->type)) {
                $names[] = $field->name;
            }
        }

        return $names;
    }
}
