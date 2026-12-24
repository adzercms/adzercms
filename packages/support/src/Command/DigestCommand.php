<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Core\Command\Body;
use AdzerCMS\Support\DigestLine;
use AdzerCMS\Support\StaffDigest;
use AdzerCMS\Support\StaffNotices;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'adzercms:digest', description: 'Tells the administrators what waits for them')]
#[Scheduled('0 9 * * *')]
final class DigestCommand
{
    public function __construct(
        private readonly StaffDigest $digest,
        private readonly StaffNotices $notices,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        InputInterface $input,
        OutputInterface $output,
        #[Option('Print the list as JSON instead of sending it')] bool $json = false,
        #[Option('Print only tickets not yet announced')] bool $new = false,
        #[Option('Mark the ticket numbers from the request body as announced')] bool $mark = false,
    ): int {
        if ($mark) {
            $output->writeln((string) $this->digest->mark(self::ids(Body::of($input))));
        } elseif ($json || $new) {
            $output->writeln(json_encode($this->printed($new), \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR));
        } else {
            $this->notices->daily();
        }

        return Command::SUCCESS;
    }

    /** @return array{summary: string, lines: list<string>, ids: list<int>} */
    private function printed(bool $new): array
    {
        $digest = $this->digest->collect($new);

        return [
            'summary' => implode('; ', array_map(fn (TranslatableInterface $part): string => $part->trans($this->translator), $digest['summary'])),
            'lines' => array_map(fn (DigestLine $line): string => implode(' ', array_filter([$line->text->trans($this->translator), $line->url])), $digest['lines']),
            'ids' => $digest['ids'],
        ];
    }

    /** @return list<int> */
    private static function ids(string $body): array
    {
        $decoded = json_decode($body, true);
        $ids = \is_array($decoded) && \is_array($decoded['ids'] ?? null) ? $decoded['ids'] : [];

        return array_values(array_map(intval(...), array_filter($ids, is_numeric(...))));
    }
}
