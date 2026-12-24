<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

trait SectionInput
{
    public function isSent(): bool
    {
        return null !== $this->request;
    }

    /** @return array<array-key, mixed>|null */
    public function input(string $key): ?array
    {
        $input = $this->request?->request->all()[$key] ?? [];

        return null === $this->request ? null : (\is_array($input) ? $input : []);
    }

    /** @return array<array-key, mixed> */
    public function uploads(string $key): array
    {
        $files = $this->request?->files->all()[$key] ?? [];

        return \is_array($files) ? $files : [];
    }
}
