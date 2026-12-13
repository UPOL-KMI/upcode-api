<?php

declare(strict_types=1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Points typed in by a person (overridden, bonus, shadow assignment) may have two decimal places';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assignment_solution CHANGE bonus_points bonus_points NUMERIC(8, 2) NOT NULL, CHANGE overridden_points overridden_points NUMERIC(8, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE shadow_assignment_points CHANGE points points NUMERIC(8, 2) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // rounds away any fraction stored in the meantime
        $this->addSql('ALTER TABLE assignment_solution CHANGE bonus_points bonus_points INT NOT NULL, CHANGE overridden_points overridden_points INT DEFAULT NULL');
        $this->addSql('ALTER TABLE shadow_assignment_points CHANGE points points INT NOT NULL');
    }
}
