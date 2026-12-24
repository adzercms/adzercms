<?php

declare(strict_types=1);

namespace AdzerCMS\TBank\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228100000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM setting WHERE name = ?', ['payment.tbank.api_url']);
    }
}
