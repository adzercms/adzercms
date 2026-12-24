<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224223100 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $shared = $this->sm->introspectTableByUnquotedName('builder_saved_blocks');
        if (!$shared->hasColumn('project_id')) {
            return;
        }
        $held = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM builder_saved_blocks WHERE project_id IS NOT NULL');
        $this->abortIf($held > 0 && !$this->sm->tableExists('builder_project_saved_blocks'), 'The saved blocks of projects wait for the module BuilderProjects of the package adzercms/builder-projects');

        $this->addSql('DELETE FROM builder_saved_blocks WHERE project_id IS NOT NULL');
        $own = $shared->edit()
            ->dropForeignKeyConstraintByUnquotedName('fk_builder_saved_blocks_project')
            ->dropIndexByUnquotedName('idx_builder_saved_blocks_project')
            ->dropColumnByUnquotedName('project_id')
            ->create();
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($shared, $own)) as $sql) {
            $this->addSql($sql);
        }
    }
}
