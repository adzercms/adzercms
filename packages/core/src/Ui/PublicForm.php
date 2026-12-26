<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Consents;
use AdzerCMS\Core\Captcha\Captcha;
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
    public const INTERVAL = '10 minutes';
    public const TRAP = 'website';
    private const GUARD = '@Core/captcha/guard.html.twig';

    public function __construct(
        private RateLimiterFactoryInterface $publicFormLimiter,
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
        return $this->publicFormLimiter->create($form.' '.$address)->consume()->isAccepted() ? null : new Refusal(t('core.form.often'));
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
}
