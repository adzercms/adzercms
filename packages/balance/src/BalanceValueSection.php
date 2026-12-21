<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Controller\Cabinet\BalanceController;
use AdzerCMS\Contracts\Text\ValueSection;
use AdzerCMS\Core\Ui\Money;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class BalanceValueSection implements ValueSection
{
    public function __construct(
        private TopUps $topUps,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function values(): array
    {
        return [
            'min_top_up' => Money::plain($this->topUps->minimum()),
            'top_up' => $this->urls->generate(BalanceController::PAGE, [], UrlGeneratorInterface::ABSOLUTE_URL),
        ];
    }
}
