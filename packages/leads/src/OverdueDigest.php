<?php

declare(strict_types=1);

namespace AdzerCMS\Leads;

use AdzerCMS\Leads\Controller\Admin\LeadController;
use AdzerCMS\Leads\Entity\Lead;
use AdzerCMS\Leads\Repository\LeadRepository;
use AdzerCMS\Support\DigestLine;
use AdzerCMS\Support\DigestSection;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final readonly class OverdueDigest implements DigestSection
{
    public function __construct(
        private LeadRepository $leads,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function lines(): array
    {
        return array_map(fn (Lead $lead): DigestLine => new DigestLine($this->translator->trans('leads.digest.line', [
            'number' => $lead->getId(),
            'name' => $lead->getName() ?? '-',
            'due' => $lead->getDue(),
            'topic' => $lead->getTopic() ?? '-',
        ]), $this->urls->generate(LeadController::LEAD, ['id' => $lead->getId()], UrlGeneratorInterface::ABSOLUTE_URL)), $this->leads->overdue());
    }

    public function summary(int $count): TranslatableInterface
    {
        return t('leads.digest.summary', ['count' => $count]);
    }
}
