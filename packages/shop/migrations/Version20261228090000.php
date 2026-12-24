<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228090000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('UPDATE setting SET name = ? WHERE name = ?', ['account.registration', 'shop.registration']);
    }
}
