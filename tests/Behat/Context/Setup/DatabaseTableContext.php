<?php

declare(strict_types=1);

/*
 * CORS GmbH
 *
 * This source file is available under the MIT license
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) CORS GmbH (https://www.cors.gmbh)
 * @license    https://opensource.org/license/mit MIT
 *
 */

namespace CORS\Bundle\AdminerBundle\Tests\Behat\Context\Setup;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use CORS\Bundle\AdminerBundle\Tests\Behat\Context\Hook\AdminerDatabaseContext;
use Doctrine\DBAL\Connection;
use Webmozart\Assert\Assert;

/**
 * Tables of a scenario in the database of the test app, the only database Adminer may work on in these scenarios.
 * Their names have to start with "behat_adminer_", the hook drops them (AdminerDatabaseContext).
 */
final class DatabaseTableContext implements Context
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * An integer primary key "id" (1, 2, … in the order of the rows) and one VARCHAR column per column of the table.
     */
    #[Given('/^the Pimcore database has a table "([^"]+)" with the rows:$/')]
    public function thePimcoreDatabaseHasATableWithTheRows(string $table, TableNode $rows): void
    {
        Assert::startsWith($table, AdminerDatabaseContext::TABLE_PREFIX);

        $columns = $rows->getRow(0);
        $this->connection->executeStatement(sprintf(
            'CREATE TABLE %s (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, %s) DEFAULT CHARSET=utf8mb4',
            $this->connection->quoteIdentifier($table),
            implode(', ', array_map(fn (string $column): string => $this->connection->quoteIdentifier($column) . ' VARCHAR(255) NULL', $columns)),
        ));

        foreach ($rows->getColumnsHash() as $row) {
            $this->connection->insert($this->connection->quoteIdentifier($table), array_combine(
                array_map($this->connection->quoteIdentifier(...), array_keys($row)),
                array_values($row),
            ));
        }
    }
}
