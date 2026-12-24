<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Core\Ui\WebLink;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Entity\Requisites;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class Organizations
{
    public const MINE = 'mine';
    public const OPERATOR = 'operator';

    /**
     * @param iterable<OrganizationPolicy> $policies
     * @param iterable<OrganizationFields> $fields
     */
    public function __construct(
        private OrganizationRepository $organizations,
        private Facsimiles $facsimiles,
        private EntityManagerInterface $em,
        #[AutowireIterator(OrganizationPolicy::class)]
        private iterable $policies,
        #[AutowireIterator(OrganizationFields::class)]
        private iterable $fields,
    ) {
    }

    /** @return list<array{template: string, context: array<string, mixed>}> */
    public function moduleFields(Organization $organization, ?Request $input = null): array
    {
        return array_values(array_filter(array_map(
            static fn (OrganizationFields $fields): ?array => $fields->fields($organization, $input),
            [...$this->fields],
        )));
    }

    /** @return array<string, array{on: bool, label: TranslatableInterface}> */
    public function moduleChecks(Organization $organization, ?Request $input = null): array
    {
        return array_merge(...array_map(
            static fn (OrganizationFields $fields): array => $fields->checks($organization, $input),
            [...$this->fields],
        ));
    }

    public function stored(Organization $organization): Stored
    {
        $modules = [];
        foreach ($this->fields as $fields) {
            $modules[$fields::class] = $fields->stored($organization);
        }

        return new Stored('organization/'.$organization->getId(), [self::values($organization), $modules]);
    }

    /** @return array{route: string, params: array<string, string>, label: TranslatableInterface} */
    public static function adding(string $scope): array
    {
        return ['route' => 'organization_form', 'params' => ['scope' => $scope, 'id' => 'new'], 'label' => t('organizations.action.add')];
    }

    /** @param array<string, string> $values */
    public function save(Organization $organization, array $values, ?Request $input = null): ?Refusal
    {
        $name = $values['name'];
        $inn = self::inn($values['inn']);

        if ('' === $name) {
            return new Refusal(t('organizations.refusal.name'));
        }
        if (null === $inn) {
            return new Refusal(t('organizations.refusal.inn'));
        }

        $same = $this->organizations->sameInn($organization->getUser(), $inn);
        if (null !== $same && $same !== $organization) {
            return new Refusal(t('organizations.refusal.inn_taken'));
        }

        if (!$organization->isOperator()) {
            $values = ['accountant' => '', 'bank_name' => '', 'bank_bik' => '', 'bank_account' => '', 'bank_correspondent' => '', 'phone' => '', 'email' => '', 'site' => ''] + $values;
        }

        $phone = '' === $values['phone'] ? null : ContactKind::Phone->normalize($values['phone']);
        if ('' !== $values['phone'] && null === $phone) {
            return new Refusal(t('organizations.refusal.phone'));
        }
        $email = '' === $values['email'] ? null : ContactKind::Email->normalize($values['email']);
        if ('' !== $values['email'] && null === $email) {
            return new Refusal(t('organizations.refusal.email'));
        }
        if ('' !== $values['site'] && !WebLink::valid($values['site'])) {
            return new Refusal(t('organizations.refusal.site'));
        }

        $kpp = self::digits($values['kpp']);
        if ('' !== $kpp && 9 !== \strlen($kpp)) {
            return new Refusal(t('organizations.refusal.kpp'));
        }
        $ogrn = self::digits($values['ogrn']);
        if ('' !== $ogrn && !\in_array(\strlen($ogrn), [13, 15], true)) {
            return new Refusal(t('organizations.refusal.ogrn'));
        }
        if ('' !== $values['okved'] && 1 !== preg_match('/^\d{2}(\.\d{1,2}){0,2}$/', $values['okved'])) {
            return new Refusal(t('organizations.refusal.okved'));
        }
        $bik = self::digits($values['bank_bik']);
        if ('' !== $bik && 9 !== \strlen($bik)) {
            return new Refusal(t('organizations.refusal.bik'));
        }
        foreach (['bank_account', 'bank_correspondent'] as $field) {
            $account = self::digits($values[$field]);
            if ('' !== $account && 20 !== \strlen($account)) {
                return new Refusal(t('organizations.refusal.account'));
            }
        }

        $organization->getRequisites()
            ->setName($name)
            ->setInn($inn)
            ->setKpp('' === $kpp ? null : $kpp)
            ->setOgrn('' === $ogrn ? null : $ogrn)
            ->setOkved(self::nullable($values['okved']))
            ->setAddress(self::nullable($values['address']))
            ->setDirector(self::nullable($values['director']))
            ->setDirectorPost(self::nullable($values['director_post']))
            ->setAccountant(self::nullable($values['accountant']))
            ->setBankName(self::nullable($values['bank_name']))
            ->setBankBik('' === $bik ? null : $bik)
            ->setBankAccount(self::nullableDigits($values['bank_account']))
            ->setBankCorrespondent(self::nullableDigits($values['bank_correspondent']));
        $organization->setActive(Toggle::On === Toggle::tryFrom($values['active']))
            ->setWithoutSeal(!$organization->isOperator() && Toggle::On === Toggle::tryFrom($values['without_seal']))
            ->setPhone($phone)
            ->setEmail($email)
            ->setSite(self::nullable($values['site']));

        $this->em->persist($organization);
        $this->em->flush();

        if (null !== $input) {
            foreach ($this->fields as $fields) {
                $fields->store($organization, $input);
            }
        }

        return null;
    }

    public function remove(Organization $organization): ?Refusal
    {
        foreach ($this->policies as $policy) {
            $refusal = $policy->removalRefusal($organization);
            if (null !== $refusal) {
                return $refusal;
            }
        }

        $this->em->remove($organization);
        $this->em->flush();

        foreach ([Facsimiles::SIGNATURE, Facsimiles::STAMP] as $kind) {
            $this->facsimiles->drop($organization, $kind);
        }

        return null;
    }

    public function keepImage(Organization $organization, string $kind, File $file): ?Refusal
    {
        $refusal = $this->facsimiles->keep($organization, $kind, $file);
        $this->em->flush();

        return $refusal;
    }

    public function dropImage(Organization $organization, string $kind): void
    {
        $this->facsimiles->drop($organization, $kind);
        $this->em->flush();
    }

    /** @return array<string, string> */
    public static function values(Organization $organization): array
    {
        return self::fields($organization->getRequisites()) + self::contacts($organization) + [
            'active' => ($organization->isActive() ? Toggle::On : Toggle::Off)->value,
            'without_seal' => ($organization->isWithoutSeal() ? Toggle::On : Toggle::Off)->value,
        ];
    }

    /** @return array<string, string> */
    public static function contacts(Organization $organization): array
    {
        return [
            'phone' => (string) $organization->getPhone(),
            'email' => (string) $organization->getEmail(),
            'site' => (string) $organization->getSite(),
        ];
    }

    /** @return array<string, string> */
    public static function input(Request $request): array
    {
        $values = [];
        foreach (array_keys(self::values(new Organization())) as $field) {
            $values[$field] = trim($request->request->getString($field));
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     *
     * @return array<string, string>
     */
    public static function hint(array $values, ?Requisites $found): array
    {
        foreach (null === $found ? [] : self::fields($found) as $field => $suggested) {
            if ('' === ($values[$field] ?? '')) {
                $values[$field] = $suggested;
            }
        }

        return $values;
    }

    /** @return array<string, string> */
    public static function fields(Requisites $requisites): array
    {
        return [
            'name' => $requisites->getName(),
            'inn' => $requisites->getInn(),
            'kpp' => (string) $requisites->getKpp(),
            'ogrn' => (string) $requisites->getOgrn(),
            'okved' => (string) $requisites->getOkved(),
            'address' => (string) $requisites->getAddress(),
            'director' => (string) $requisites->getDirector(),
            'director_post' => (string) $requisites->getDirectorPost(),
            'accountant' => (string) $requisites->getAccountant(),
            'bank_name' => (string) $requisites->getBankName(),
            'bank_bik' => (string) $requisites->getBankBik(),
            'bank_account' => (string) $requisites->getBankAccount(),
            'bank_correspondent' => (string) $requisites->getBankCorrespondent(),
        ];
    }

    public static function inn(string $typed): ?string
    {
        $inn = self::digits($typed);

        return \in_array(\strlen($inn), [10, 12], true) ? $inn : null;
    }

    private static function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    private static function nullableDigits(string $value): ?string
    {
        $digits = self::digits($value);

        return '' === $digits ? null : $digits;
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);

        return '' === $value ? null : $value;
    }
}
