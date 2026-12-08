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

namespace CORS\Bundle\AdminerBundle\Tests\Behat\Context\Hook;

use Behat\Behat\Context\Context;
use Behat\Hook\AfterScenario;
use Behat\Hook\BeforeScenario;
use Doctrine\DBAL\Connection;
use Pimcore\Cache;

/**
 * Keeps what Adminer sees to the database of the test app.
 *
 * Adminer connects with the credentials of the Pimcore connection and offers every database that user can see; the
 * test runs share their MySQL server with other projects (the kit's database server), whose databases no scenario may
 * list. PimcoreAdminerPlugin::databases() reads the list from Pimcore's cache first (key "pimcore_adminer_databases",
 * stored in the database of the lane, so the web server reads what this process writes): every scenario starts with a
 * list that names the Pimcore database only, and the key is removed afterwards.
 *
 * The tables the scenarios create (prefix "behat_adminer_") are dropped before and after every scenario.
 */
final class AdminerDatabaseContext implements Context
{
    public const string DATABASES_CACHE_KEY = 'pimcore_adminer_databases';

    public const string TABLE_PREFIX = 'behat_adminer_';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[BeforeScenario]
    public function limitTheDatabasesToThePimcoreDatabase(): void
    {
        $this->dropScenarioTables();

        Cache::save([(string) $this->connection->getDatabase()], self::DATABASES_CACHE_KEY, [], null, 0, true);
    }

    #[AfterScenario]
    public function forgetTheDatabases(): void
    {
        Cache::remove(self::DATABASES_CACHE_KEY);

        $this->dropScenarioTables();
    }

    private function dropScenarioTables(): void
    {
        $tables = $this->connection->fetchFirstColumn(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE ?',
            [str_replace('_', '\_', self::TABLE_PREFIX) . '%'],
        );

        foreach ($tables as $table) {
            $this->connection->executeStatement('DROP TABLE ' . $this->connection->quoteIdentifier((string) $table));
        }
    }
}
