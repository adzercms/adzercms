<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Opotopo\Entity\Item;

/**
 * @phpstan-type Failure array{tag: ?string, commit: ?string, code: string, details: array<string, string>}
 */
// ACMS-OTO-0009
final readonly class GitSource
{
    public string $repositoryUrl;
    public string $deployKey;
    public string $webhookUrl;

    /** @var list<Failure> */
    public array $failures;

    /** @param array<mixed> $answer */
    public function __construct(public Item $item, array $answer)
    {
        $this->repositoryUrl = self::text($answer['repositoryUrl'] ?? null);
        $this->deployKey = self::text($answer['deployPublicKey'] ?? null);
        $this->webhookUrl = self::text($answer['webhookUrl'] ?? null);

        $failures = [];
        if (\is_array($answer['failure'] ?? null)) {
            $failures[] = self::failure(null, null, $answer['failure']);
        }
        foreach (\is_array($answer['tagFailures'] ?? null) ? $answer['tagFailures'] : [] as $tag) {
            if (\is_array($tag) && \is_array($tag['failure'] ?? null)) {
                $failures[] = self::failure(self::text($tag['tag'] ?? null), self::text($tag['commit'] ?? null), $tag['failure']);
            }
        }
        $this->failures = $failures;
    }

    /**
     * @param array<mixed> $failure
     *
     * @return Failure
     */
    private static function failure(?string $tag, ?string $commit, array $failure): array
    {
        $details = [];
        foreach (\is_array($failure['details'] ?? null) ? $failure['details'] : [] as $name => $value) {
            $details[(string) $name] = self::text($value);
        }

        return ['tag' => $tag, 'commit' => $commit, 'code' => self::text($failure['code'] ?? null), 'details' => $details];
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
