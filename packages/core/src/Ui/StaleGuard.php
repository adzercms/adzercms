<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Refusal;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

final readonly class StaleGuard
{
    public const string FIELD = '_opened';

    public function __construct(
        private RequestStack $requests,
        #[Autowire('%kernel.secret%')]
        private string $secret,
    ) {
    }

    #[AsTwigFunction('opened_field', isSafe: ['html'])]
    public function field(Stored $stored): string
    {
        $passed = true === $this->requests->getMainRequest()?->attributes->get(self::passed($stored));

        return sprintf(
            '<input type="hidden" name="%s[%s]" value="%s">',
            self::FIELD,
            htmlspecialchars($stored->record, \ENT_QUOTES),
            htmlspecialchars(($passed ? null : $this->sent($stored)) ?? $this->digest($stored), \ENT_QUOTES),
        );
    }

    /** @param array<string, string|int> $params */
    public function refusal(Stored $stored, ?string $route = null, array $params = []): ?Refusal
    {
        return null === $this->requests->getMainRequest() || hash_equals($this->digest($stored), $this->sent($stored) ?? '') ? null : new Refusal(t('core.form.stale'), $route, $params);
    }

    public function pass(Stored $stored): void
    {
        $this->requests->getMainRequest()?->attributes->set(self::passed($stored), true);
    }

    /**
     * @template T of array|object
     *
     * @param T|Refusal $outcome
     *
     * @return T|array<string, Refusal>
     */
    public static function fields(array|object $outcome): array|object
    {
        return $outcome instanceof Refusal ? [self::FIELD => $outcome] : $outcome;
    }

    private static function passed(Stored $stored): string
    {
        return self::FIELD.'.'.$stored->record;
    }

    private function sent(Stored $stored): ?string
    {
        $opened = $this->requests->getMainRequest()?->request->all()[self::FIELD] ?? null;
        $digest = \is_array($opened) ? $opened[$stored->record] ?? null : null;

        return \is_string($digest) ? $digest : null;
    }

    private function digest(Stored $stored): string
    {
        return hash_hmac('sha256', json_encode([$stored->record, $stored->values], \JSON_THROW_ON_ERROR), $this->secret);
    }
}
