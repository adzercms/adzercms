<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Rule;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

final readonly class SiteOperator implements Owner, Rule
{
    public const PHONE = 'organizations.phone';
    public const EMAIL = 'organizations.email';
    public const PHONE_MASKED = 'organizations.phone_masked';
    private const SHOWN_DIGITS = 4;
    private const HIDDEN = '·';

    public function __construct(private OrganizationRepository $organizations, private Settings $settings)
    {
    }

    public function settingFields(): array
    {
        return [
            new Field(self::PHONE, t('organizations.setting.phone'), zoned: true),
            new Field(self::EMAIL, t('organizations.setting.email'), Type::Email, zoned: true),
            new Field(self::PHONE_MASKED, t('organizations.setting.phone_masked'), Type::Toggle),
        ];
    }

    public function check(Field $field, string $value): ?Refusal
    {
        return self::PHONE === $field->name && null === ContactKind::Phone->normalize($value) ? new Refusal(t('organizations.refusal.phone')) : null;
    }

    public function organization(): ?Organization
    {
        return $this->organizations->ofOperator(true)[0] ?? null;
    }

    public function email(Organization $operator): string
    {
        return $this->settings->get(self::EMAIL) ?: (string) $operator->getEmail();
    }

    /** @return array{name: string, phone: array{text: string, href: string, mask?: string}|null}|null */
    #[AsTwigFunction('site_operator')]
    public function shown(): ?array
    {
        $operator = $this->organization();

        return null === $operator ? null : ['name' => $operator->getRequisites()->getName(), 'phone' => $this->phone($operator)];
    }

    /** @return array{text: string, href: string, mask?: string}|null */
    public function phone(Organization $operator): ?array
    {
        $phone = ContactKind::Phone->normalize($this->settings->get(self::PHONE)) ?? (string) $operator->getPhone();
        if ('' === $phone) {
            return null;
        }
        $display = ContactKind::Phone->display($phone);
        if (!$this->settings->on(self::PHONE_MASKED)) {
            return ['text' => $display, 'href' => ContactKind::Phone->href($phone)];
        }
        $shown = 0;

        return [
            'mask' => (string) preg_replace_callback('/\d/', static function (array $digit) use (&$shown): string {
                return ++$shown > self::SHOWN_DIGITS ? self::HIDDEN : $digit[0];
            }, $display),
            'text' => base64_encode($display),
            'href' => base64_encode(ContactKind::Phone->href($phone)),
        ];
    }
}
