<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Photo;

use AdzerCMS\Contracts\Refusal;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final readonly class SentPhotos
{
    public const string ADDED = 'added';

    /**
     * @param list<string>       $kept
     * @param list<UploadedFile> $added
     */
    public function __construct(public array $kept = [], public array $added = [])
    {
    }

    /** @param list<string> $held */
    public static function of(Request $request, string $field, array $held): self
    {
        return new self(
            array_values(array_intersect(array_unique(array_filter($request->request->all($field), \is_string(...))), $held)),
            array_values(array_filter($request->files->all(self::ADDED), static fn (mixed $file): bool => $file instanceof UploadedFile)),
        );
    }

    public function refusal(int $limit): ?Refusal
    {
        return Photos::refusal($this->added)
            ?? (\count($this->kept) + \count($this->added) > $limit ? new Refusal(t('core.photo.limit', ['limit' => $limit])) : null);
    }

    /** @return list<string> */
    public function store(Photos $photos, string $place, int $side): array
    {
        return [...$this->kept, ...array_map(static fn (UploadedFile $photo): string => $photos->store($photo, $place, $side), $this->added)];
    }
}
