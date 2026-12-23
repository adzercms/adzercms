<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Site;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\LegalForm;
use AdzerCMS\Organizations\SiteOperator;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Block;
use AdzerCMS\Pages\Category;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class ContactsBlock implements Block
{
    public function __construct(private SiteOperator $operator, private Settings $settings)
    {
    }

    public function key(): string
    {
        return 'contacts';
    }

    public function label(): TranslatableInterface
    {
        return t('organizations.block.contacts');
    }

    public function category(): Category
    {
        return Category::Contact;
    }

    public function icon(): string
    {
        return 'pin';
    }

    public function fields(): array
    {
        return [new Field(self::TITLE, t('organizations.block.title'))];
    }

    public function template(): string
    {
        return '@Organizations/site/contacts.html.twig';
    }

    public function data(array $values, Album $album): array
    {
        $operator = $this->operator->organization();

        if (null === $operator) {
            return [];
        }

        $requisites = $operator->getRequisites();
        $phone = $this->operator->phone((string) $operator->getPhone());
        $email = (string) $operator->getEmail();
        $site = (string) $operator->getSite();
        $post = (string) $requisites->getDirectorPost();

        return [
            'name' => LegalForm::full($requisites->getName()),
            'short' => $requisites->getName(),
            'contacts' => array_filter([
                'phone' => null === $phone ? null : ['label' => t('core.contact.phone')] + $phone,
                'email' => '' === $email ? null : ['label' => t('core.contact.email'), 'text' => $email, 'href' => ContactKind::Email->href($email)],
                'site' => '' === $site ? null : ['label' => t('organizations.form.site'), 'text' => parse_url($site, \PHP_URL_HOST) ?: $site, 'href' => $site],
            ]),
            'requisites' => array_filter([
                'inn' => ['label' => t('organizations.column.inn'), 'value' => $requisites->getInn()],
                'kpp' => ['label' => t('organizations.form.kpp'), 'value' => (string) $requisites->getKpp()],
                'ogrn' => ['label' => t('organizations.form.ogrn'), 'value' => (string) $requisites->getOgrn()],
                'okved' => ['label' => t('organizations.form.okved'), 'value' => (string) $requisites->getOkved()],
                'address' => ['label' => t('organizations.form.address'), 'value' => (string) $requisites->getAddress()],
                'director' => ['label' => '' === $post ? t('organizations.form.head') : t($post), 'value' => (string) $requisites->getDirector()],
                'bank_name' => ['label' => t('organizations.column.bank'), 'value' => (string) $requisites->getBankName()],
                'bank_bik' => ['label' => t('organizations.form.bik'), 'value' => (string) $requisites->getBankBik()],
                'bank_account' => ['label' => t('organizations.form.account'), 'value' => (string) $requisites->getBankAccount()],
                'bank_correspondent' => ['label' => t('organizations.form.correspondent'), 'value' => (string) $requisites->getBankCorrespondent()],
            ], static fn (array $fact): bool => '' !== $fact['value']),
        ];
    }

    public function schema(array $values): ?array
    {
        $operator = $this->operator->organization();

        if (null === $operator) {
            return null;
        }

        $requisites = $operator->getRequisites();

        return ['@type' => 'ContactPage', 'mainEntity' => array_filter([
            '@type' => 'Organization',
            'name' => $requisites->getName(),
            'legalName' => LegalForm::full($requisites->getName()),
            'taxID' => $requisites->getInn(),
            'address' => (string) $requisites->getAddress(),
            'telephone' => $this->settings->on(SiteOperator::PHONE_MASKED) ? '' : ($this->operator->phone((string) $operator->getPhone())['text'] ?? ''),
            'email' => (string) $operator->getEmail(),
            'url' => (string) $operator->getSite(),
        ], static fn (string $value): bool => '' !== $value)];
    }

    public function sources(): array
    {
        return [Organization::class];
    }

    public function check(Field $field, string $value): ?Refusal
    {
        return null;
    }
}
