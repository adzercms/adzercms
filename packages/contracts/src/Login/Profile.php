<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Login;

final readonly class Profile
{
    public function __construct(
        public string $id,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $account = null,
        public bool $phoneVerified = false,
        public bool $emailVerified = false,
        public ?string $picture = null,
    ) {
    }

    public function label(): ?string
    {
        $name = trim($this->firstName.' '.$this->lastName);

        return $this->account ?? ('' === $name ? null : $name);
    }
}
