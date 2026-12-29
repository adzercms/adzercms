<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230003000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $numbers = array_map(strval(...), $this->connection->fetchFirstColumn("SELECT number FROM balance_account WHERE number LIKE 'u%' ORDER BY number"));
        $taken = array_fill_keys($numbers, true);

        foreach ($numbers as $number) {
            $full = 'u'.str_pad(substr($number, 1), 6, '0', \STR_PAD_LEFT);

            if (1 === preg_match('/^u\d{1,5}$/', $number) && !isset($taken[$full])) {
                $taken[$full] = true;
                $this->addSql('UPDATE balance_account SET number = ? WHERE number = ?', [$full, $number]);
                $this->addSql('UPDATE payment SET payer = ? WHERE payer = ?', [$full, $number]);
            }
        }
    }
}
