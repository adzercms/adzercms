<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

enum RecordGroup: string
{
    case Record = 'record';
    case Related = 'related';
}
