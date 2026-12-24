<?php

declare(strict_types=1);

namespace AdzerCMS\Leads\Site;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Leads\Intake;
use AdzerCMS\Leads\LeadForm;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Block;
use AdzerCMS\Pages\Category;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class LeadBlock implements Block
{
    private const TEXT = 'text';

    public function __construct(private LeadForm $form)
    {
    }

    public function key(): string
    {
        return 'lead';
    }

    public function label(): TranslatableInterface
    {
        return t('leads.block.lead');
    }

    public function category(): Category
    {
        return Category::Contact;
    }

    public function icon(): string
    {
        return 'lead';
    }

    public function fields(): array
    {
        return [
            new Field(self::TITLE, t('leads.block.title')),
            new Field(self::TEXT, t('leads.block.text'), Type::Markup),
            new Field(Intake::TOPIC, t('leads.field.topic')),
        ];
    }

    public function template(): string
    {
        return '@Leads/site/lead.html.twig';
    }

    public function data(array $values, Album $album): array
    {
        return ['form' => $this->form->inline($values[Intake::TOPIC] ?? null)];
    }

    public function schema(array $values): ?array
    {
        return null;
    }

    public function sources(): array
    {
        return [];
    }

    public function check(Field $field, string $value): ?Refusal
    {
        return null;
    }
}
