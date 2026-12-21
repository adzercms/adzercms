<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

final readonly class SiteOperator implements Owner
{
    public const PHONE_MASKED = 'organizations.phone_masked';
    private const SHOWN_DIGITS = 4;
    private const HIDDEN = '·';

    public function __construct(private OrganizationRepository $organizations, private Settings $settings)
    {
    }

    public function settingFields(): array
    {
        return [new Field(self::PHONE_MASKED, t('organizations.setting.phone_masked'), Type::Toggle)];
    }

    public function organization(): ?Organization
    {
        return $this->organizations->ofOperator(true)[0] ?? null;
    }

    /** @return array{name: string, phone: array{text: string, href: string, mask?: string}|null}|null */
    #[AsTwigFunction('site_operator')]
    public function shown(): ?array
    {
        $operator = $this->organization();

        return null === $operator ? null : ['name' => $operator->getRequisites()->getName(), 'phone' => $this->phone((string) $operator->getPhone())];
    }

    /** @return array{text: string, href: string, mask?: string}|null */
    public function phone(string $phone): ?array
    {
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
