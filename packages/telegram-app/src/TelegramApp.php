<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramApp;

use AdzerCMS\Contracts\Login\MiniApp;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\TelegramApp\Controller\EntryController;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class TelegramApp implements MiniApp, Guided
{
    public const SERVICE = 'telegram';
    public const BOT = 'bot';

    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function service(): string
    {
        return self::SERVICE;
    }

    public function name(): TranslatableInterface
    {
        return t('telegramapp.name');
    }

    public function credentials(): array
    {
        return [new Field(self::BOT, t('telegramapp.bot'), Type::Decimal, required: true)];
    }

    public function guide(): array
    {
        return [
            t('telegramapp.guide.bot'),
            t('telegramapp.guide.app', ['url' => $this->urls->generate(EntryController::ENTRY, [], UrlGeneratorInterface::ABSOLUTE_URL)]),
            t('telegramapp.guide.id'),
        ];
    }
}
