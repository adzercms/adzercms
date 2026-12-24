<?php

declare(strict_types=1);

namespace AdzerCMS\Leads;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Leads\Entity\Lead;
use AdzerCMS\Leads\Entity\LeadEntry;
use AdzerCMS\Leads\Entity\Stage;
use AdzerCMS\Leads\Repository\StageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final readonly class Handling
{
    public const STAGE = 'stage';
    public const MANAGER = 'manager';
    public const DUE = 'due';
    public const AMOUNT = 'amount';
    public const REASON = 'reason';
    public const NOTE = 'note';
    public const DUE_FORMAT = 'Y-m-d\TH:i';

    public function __construct(
        private StageRepository $stages,
        private UserRepository $users,
        private LoginNames $logins,
        private TranslatorInterface $translator,
        private EntityManagerInterface $em,
    ) {
    }

    /** @return array<int, string> */
    public function managers(): array
    {
        return $this->logins->ofMany($this->users->admins());
    }

    /** @return list<Stage> */
    public function stages(Lead $lead): array
    {
        return array_values(array_filter($this->stages->funnel(), static fn (Stage $stage): bool => !$stage->getGroup()->closed() || $stage === $lead->getStage()));
    }

    /** @return list<Stage> */
    public function outcomes(): array
    {
        return array_values(array_filter($this->stages->funnel(), static fn (Stage $stage): bool => $stage->getGroup()->closed()));
    }

    /** @return array<string, Refusal> */
    public function save(Lead $lead, User $author, ParameterBag $input): array
    {
        $stage = self::chosen($this->stages($lead), $input);
        $manager = $input->getInt(self::MANAGER);
        $chosen = array_find($this->users->admins(), static fn (User $admin): bool => $admin->getId() === $manager);
        $due = trim($input->getString(self::DUE));
        $at = \DateTimeImmutable::createFromFormat('!'.self::DUE_FORMAT, $due);
        $amount = trim($input->getString(self::AMOUNT));
        $reason = trim($input->getString(self::REASON));

        $refusals = array_filter([
            self::STAGE => null === $stage ? new Refusal(t('leads.refusal.stage')) : null,
            self::MANAGER => 0 !== $manager && null === $chosen ? new Refusal(t('leads.refusal.manager')) : null,
            self::DUE => '' === $due || (false !== $at && $at->format(self::DUE_FORMAT) === $due) ? null : new Refusal(t('leads.refusal.due')),
            self::AMOUNT => '' === $amount || null !== Money::parse($amount) ? null : new Refusal(t('leads.refusal.amount')),
            self::REASON => self::unreasoned($stage, $reason),
        ]);
        if ([] !== $refusals || null === $stage) {
            return $refusals;
        }

        $this->record($lead, $author, static fn () => $lead->handle($stage, $chosen, '' === $due || false === $at ? null : $at, Money::parse($amount), '' === $reason ? null : $reason));

        return [];
    }

    /** @return array<string, Refusal> */
    public function close(Lead $lead, User $author, ParameterBag $input): array
    {
        $stage = self::chosen($this->outcomes(), $input);
        $reason = trim($input->getString(self::REASON));

        $refusals = array_filter([
            self::STAGE => null === $stage ? new Refusal(t('leads.refusal.stage')) : null,
            self::REASON => self::unreasoned($stage, $reason),
        ]);
        if ([] !== $refusals || null === $stage) {
            return $refusals;
        }

        $this->record($lead, $author, static fn () => $lead->move($stage, '' === $reason ? null : $reason));

        return [];
    }

    public static function stored(Lead $lead): Stored
    {
        return new Stored('lead/'.$lead->getId(), [$lead->getStage()->getId(), $lead->getManager()?->getId(), $lead->getDue()?->format(self::DUE_FORMAT), $lead->getAmount(), $lead->getReason()]);
    }

    public static function closed(Lead $lead): Stored
    {
        return new Stored('lead_close/'.$lead->getId(), [$lead->getStage()->getId(), $lead->getReason()]);
    }

    public function note(Lead $lead, User $author, string $note): ?Refusal
    {
        $note = trim($note);
        if ('' === $note || mb_strlen($note) > LeadEntry::NOTE) {
            return new Refusal(t('leads.refusal.note', ['limit' => LeadEntry::NOTE]));
        }

        $this->em->persist(new LeadEntry($lead, $author, $note));
        $this->em->flush();

        return null;
    }

    /** @param \Closure(): void $change */
    private function record(Lead $lead, User $author, \Closure $change): void
    {
        $was = $this->shown($lead);
        $change();
        $changes = [];
        foreach ($this->shown($lead) as $field => $now) {
            if ($was[$field] !== $now) {
                $changes[] = ['field' => $field, 'was' => $was[$field], 'now' => $now];
            }
        }
        if ([] !== $changes) {
            $this->em->persist(new LeadEntry($lead, $author, changes: $changes));
        }
        $this->em->flush();
    }

    /** @param list<Stage> $stages */
    private static function chosen(array $stages, ParameterBag $input): ?Stage
    {
        $id = $input->getInt(self::STAGE);

        return array_find($stages, static fn (Stage $stage): bool => $stage->getId() === $id);
    }

    private static function unreasoned(?Stage $stage, string $reason): ?Refusal
    {
        return StageGroup::Refused === $stage?->getGroup() && ('' === $reason || mb_strlen($reason) > Lead::REASON)
            ? new Refusal(t('leads.refusal.reason', ['limit' => Lead::REASON]))
            : null;
    }

    /** @return array<string, ?string> */
    private function shown(Lead $lead): array
    {
        $manager = $lead->getManager();
        $due = $lead->getDue();
        $amount = $lead->getAmount();

        return [
            self::STAGE => $lead->getStage()->label()->trans($this->translator),
            self::MANAGER => null === $manager ? null : $this->logins->of($manager),
            self::DUE => null === $due ? null : $this->translator->trans('core.moment.day_time', ['at' => $due]),
            self::AMOUNT => null === $amount ? null : Money::rubles($amount)->trans($this->translator),
            self::REASON => $lead->getReason(),
        ];
    }
}
