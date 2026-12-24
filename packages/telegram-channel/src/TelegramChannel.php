<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramChannel;

use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Posts\BotPostChannel;
use AdzerCMS\TelegramBot\TelegramBotGateway;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final class TelegramChannel extends BotPostChannel
{
    public function __construct(TelegramBotGateway $bot, Switches $switches)
    {
        parent::__construct($bot, $switches);
    }

    public function name(): TranslatableInterface
    {
        return t('telegramchannel.name');
    }

    public function guide(): array
    {
        return [t('telegramchannel.guide.bot'), t('telegramchannel.guide.administrator'), t('telegramchannel.guide.address')];
    }
}
