<?php

declare(strict_types=1);

namespace AdzerCMS\MaxChannel;

use AdzerCMS\Core\Module\Switches;
use AdzerCMS\MaxBot\MaxBotGateway;
use AdzerCMS\Posts\BotPostChannel;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final class MaxChannel extends BotPostChannel
{
    public function __construct(MaxBotGateway $bot, Switches $switches)
    {
        parent::__construct($bot, $switches);
    }

    public function name(): TranslatableInterface
    {
        return t('maxchannel.name');
    }

    public function guide(): array
    {
        return [t('maxchannel.guide.bot'), t('maxchannel.guide.administrator'), t('maxchannel.guide.address')];
    }
}
