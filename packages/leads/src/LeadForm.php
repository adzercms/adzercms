<?php

declare(strict_types=1);

namespace AdzerCMS\Leads;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Attachment\Allowance;
use Symfony\Component\HttpFoundation\ParameterBag;

final readonly class LeadForm
{
    private const INLINE = '@Leads/_inline.html.twig';

    public function __construct(private Subjects $subjects, private LeadSettings $settings)
    {
    }

    /** @return array{template: string, context: array<string, mixed>} */
    public function inline(?string $topic): array
    {
        return ['template' => self::INLINE, 'context' => $this->context(new ParameterBag([Intake::TOPIC => $topic ?? '']))];
    }

    /**
     * @param array<string, Refusal> $refusals
     *
     * @return array{topic: ?string, input: array<mixed>, refusals: array<string, Refusal>, subjects: list<array{template: string, context: array<string, mixed>}>, allowance: ?Allowance}
     */
    public function context(ParameterBag $input, array $refusals = []): array
    {
        return [
            'topic' => Intake::topic($input),
            'input' => $input->all(),
            'refusals' => $refusals,
            'subjects' => $this->subjects->fields($input),
            'allowance' => $this->settings->attachments(),
        ];
    }
}
