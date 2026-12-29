<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Consents;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Captcha\Captcha;
use AdzerCMS\Core\Entity\User;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

use function Symfony\Component\Translation\t;

final readonly class PublicForm
{
    public const LIMITER = 'public_form';
    public const LIMIT = 5;
    public const SERIES_LIMITER = 'form_series';
    public const SERIES_LIMIT = 30;
    public const INTERVAL = '10 minutes';
    public const TRAP = 'website';
    private const GUARD = '@Core/captcha/guard.html.twig';

    public function __construct(
        private RateLimiterFactoryInterface $publicFormLimiter,
        private RateLimiterFactoryInterface $formSeriesLimiter,
        private Captcha $captcha,
        private Consents $consents,
        private TranslatorInterface $translator,
    ) {
    }

    public static function trapped(ParameterBag $input): bool
    {
        return '' !== trim($input->getString(self::TRAP));
    }

    public function refusal(Request $request, string $form): ?Refusal
    {
        return $this->captcha->passed($request)
            ? $this->often($form, (string) $request->getClientIp())
            : new Refusal(t('core.form.captcha'));
    }

    public function often(string $form, string $address): ?Refusal
    {
        return self::exceeded($this->publicFormLimiter, $form, $address);
    }

    public function written(string $form, User $author): ?Refusal
    {
        return self::authored($this->publicFormLimiter, $form, $author);
    }

    public function series(string $form, User $author): ?Refusal
    {
        return self::authored($this->formSeriesLimiter, $form, $author);
    }

    #[AsTwigFunction('form_guard', needsEnvironment: true, isSafe: ['html'])]
    public function guard(Environment $twig): string
    {
        return $twig->render(self::GUARD, ['trap' => self::TRAP, 'captcha' => $this->captcha->widget()]);
    }

    #[AsTwigFunction('privacy_note', isSafe: ['html'])]
    public function privacy(): string
    {
        $policy = $this->consents->legal('privacy', $this->translator->trans('core.form.policy'));

        return '' === $policy ? '' : sprintf('<p class="hint">%s</p>', $this->translator->trans('core.form.privacy', ['policy' => $policy]));
    }

    private static function authored(RateLimiterFactoryInterface $limiter, string $form, User $author): ?Refusal
    {
        return Role::Admin === $author->getRole() ? null : self::exceeded($limiter, $form, (string) $author->getId());
    }

    private static function exceeded(RateLimiterFactoryInterface $limiter, string $form, string $sender): ?Refusal
    {
        return $limiter->create($form.' '.$sender)->consume()->isAccepted() ? null : new Refusal(t('core.form.often'));
    }
}
