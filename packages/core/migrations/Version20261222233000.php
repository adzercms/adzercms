<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222233000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE notice SET body = '' WHERE event IN ('core.event.password_issued', 'core.event.registered') AND status <> 'deferred'");
    }
}
