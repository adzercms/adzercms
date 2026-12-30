<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

// ACMS-CORE-1378
enum AdminSection: string
{
    case Organizations = 'admin_organizations';
    case Security = 'admin_hosting_security';
    case Nodes = 'admin_nodes';
}
