<?php

declare(strict_types=1);

namespace AdzerCMS\Morphology;

use AdzerCMS\Morphology\Unit\Unit;
use Composer\InstalledVersions;

final class Analyzer
{
    private const string UNKNOWN = 'UNKN';

    /** @var list<list<Unit>> */
    private array $groups = [];
    private ProbabilityEstimator $estimator;

    public function __construct(private readonly Language $language)
    {
    }

    /**
     * @return non-empty-list<Parse>
     */
    public function parse(string $word): array
    {
        if (1 !== preg_match('/^[\p{L}\p{N}]+$/Du', $word)) {
            throw new \InvalidArgumentException(\sprintf('The token "%s" is not letters and digits', $word));
        }

        return array_map(
            static fn (Analysis $analysis): Parse => new Parse($analysis->tag->value, $analysis->normalForm, $analysis->score),
            $this->analyze($word),
        );
    }

    /**
     * @return non-empty-list<Analysis>
     */
    private function analyze(string $word): array
    {
        if ([] === $this->groups) {
            $this->load();
        }
        $lower = mb_strtolower($word);
        $seen = new Seen();
        $analyses = [];
        foreach ($this->groups as $group) {
            foreach ($group as $unit) {
                array_push($analyses, ...$unit->parse($word, $lower, $seen));
            }
            if ([] !== $analyses) {
                return $this->estimator->apply($lower, $analyses);
            }
        }

        return [new Analysis($lower, new Tag(self::UNKNOWN), $lower, 1.0, null)];
    }

    private function load(): void
    {
        $dictionary = new Dictionary(InstalledVersions::getInstallPath($this->language->dictionary()).'/data');
        $this->estimator = new ProbabilityEstimator($dictionary->probabilities);
        $this->groups = $this->language->units($dictionary, $this->analyze(...));
    }
}
