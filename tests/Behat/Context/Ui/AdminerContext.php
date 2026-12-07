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

namespace CORS\Bundle\AdminerBundle\Tests\Behat\Context\Ui;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use CoreShop\Bundle\TestBundle\Element\Studio\MainNavigationElementInterface;
use CORS\Bundle\AdminerBundle\lib\Pim\AdminerPaths;
use CORS\Bundle\AdminerBundle\Tests\Behat\Context\Hook\AdminerDatabaseContext;
use CORS\Bundle\AdminerBundle\Tests\Behat\Element\AdminerElement;
use Doctrine\DBAL\Connection;
use Pimcore\Cache;
use Webmozart\Assert\Assert;

/**
 * Adminer in its Studio widget, served by the lane's web server: what the iframe shows and what the browser gets.
 * "the Pimcore database" in a step argument stands for the database of the test app (the lane's database).
 */
final class AdminerContext implements Context
{
    private const PIMCORE_DATABASE = 'the Pimcore database';

    /**
     * @var array{status: int, headers: array<string, string>}|null
     */
    private ?array $response = null;

    private string $requested = '';

    public function __construct(
        private AdminerElement $adminer,
        private MainNavigationElementInterface $mainNavigation,
        private Connection $connection,
    ) {
    }

    #[Given('/^Pimcore\'s cache lists the databases "([^"]+)" for Adminer$/')]
    public function pimcoresCacheListsTheDatabasesForAdminer(string $databases): void
    {
        Cache::save($this->databases($databases), AdminerDatabaseContext::DATABASES_CACHE_KEY, [], null, 0, true);
    }

    #[Then('/^the (CoreShop adminer panel) should show Adminer connected to the Pimcore database$/')]
    public function thePanelShouldShowAdminerConnectedToThePimcoreDatabase(string $panel): void
    {
        $page = $this->adminer->getPage($panel);
        $database = (string) $this->connection->getDatabase();

        Assert::false($page['login'], 'Adminer shows its login form.');
        Assert::same($page['database'], $database, 'Adminer has the database "%s" selected instead of "%s".');
        // "Database: <name>" in the language the browser asks for (Adminer follows Accept-Language)
        Assert::endsWith($page['heading'], ': ' . $database);
    }

    #[Then('/^the (CoreShop adminer panel) should offer the databases "([^"]+)"$/')]
    public function thePanelShouldOfferTheDatabases(string $panel, string $databases): void
    {
        Assert::same($this->adminer->getPage($panel)['databases'], $this->databases($databases));
    }

    #[Then('/^the (CoreShop adminer panel) should list the table "([^"]+)"$/')]
    public function thePanelShouldListTheTable(string $panel, string $table): void
    {
        $tables = $this->adminer->getTables($panel);

        Assert::inArray($table, $tables, sprintf('Adminer does not list the table "%s" (it lists %d tables).', $table, \count($tables)));
    }

    #[When('/^I select the data of the table "([^"]+)" in the (CoreShop adminer panel)$/')]
    public function iSelectTheDataOfTheTableInThePanel(string $table, string $panel): void
    {
        $this->adminer->selectTable($panel, $table);
    }

    #[Then('/^the (CoreShop adminer panel) should show the rows:$/')]
    public function thePanelShouldShowTheRows(string $panel, TableNode $rows): void
    {
        $shown = array_map(static fn (array $row): array => self::sortedLike($row, $rows->getRow(0)), $this->adminer->getSelectedRows($panel));

        Assert::same($shown, $rows->getColumnsHash(), sprintf('Adminer shows the rows %s.', json_encode($shown, \JSON_UNESCAPED_UNICODE)));
    }

    #[When('/^I execute the SQL command "([^"]+)" in the (CoreShop adminer panel)$/')]
    public function iExecuteTheSqlCommandInThePanel(string $query, string $panel): void
    {
        $this->adminer->executeSql($panel, $query);
    }

    #[Then('/^the (CoreShop adminer panel) should show the result:$/')]
    public function thePanelShouldShowTheResult(string $panel, TableNode $rows): void
    {
        $result = $this->adminer->getSqlResult($panel);

        Assert::isEmpty($result['errors'], sprintf('Adminer shows the errors "%s".', implode('", "', $result['errors'])));
        Assert::same($result['rows'], $rows->getColumnsHash(), sprintf('Adminer shows the result %s.', json_encode($result, \JSON_UNESCAPED_UNICODE)));
    }

    #[Then('/^the (CoreShop adminer panel) should report "([^"]+)"$/')]
    public function thePanelShouldReport(string $panel, string $message): void
    {
        $result = $this->adminer->getSqlResult($panel);

        Assert::isEmpty($result['errors'], sprintf('Adminer shows the errors "%s".', implode('", "', $result['errors'])));
        Assert::true(
            [] !== array_filter($result['messages'], static fn (string $text): bool => str_contains($text, $message)),
            sprintf('Adminer reports "%s" instead of "%s".', implode('", "', $result['messages']), $message),
        );
    }

    #[Then('/^the SQL command of the (CoreShop adminer panel) should suggest the tables? "([^"]+)"$/')]
    public function theSqlCommandShouldSuggestTheTables(string $panel, string $tables): void
    {
        $suggestions = $this->adminer->getSqlSuggestions($panel);

        foreach ($this->split($tables) as $table) {
            Assert::inArray($table, $suggestions, sprintf('The SQL command does not suggest the table "%s".', $table));
        }
    }

    #[Then('/^the SQL command of the (CoreShop adminer panel) should suggest for the table "([^"]+)" exactly the columns "([^"]+)"$/')]
    public function theSqlCommandShouldSuggestForTheTableTheColumns(string $panel, string $table, string $columns): void
    {
        Assert::same($this->adminer->getSqlSuggestions($panel, $table), ['# ' . $table, ...$this->split($columns)]);
    }

    /**
     * Every stylesheet and script that is not loaded from another host has to come from one of the bundle's two asset
     * routes; none may be relative (Adminer's own `./static/…` URLs would resolve next to the route).
     */
    #[Then('/^the (CoreShop adminer panel) should load its stylesheets and scripts through the routes of the bundle$/')]
    public function thePanelShouldLoadItsStylesheetsAndScriptsThroughTheRoutesOfTheBundle(string $panel): void
    {
        $resources = $this->adminer->getResources($panel);
        Assert::notEmpty($resources);

        $outside = array_filter(
            $resources,
            static fn (array $resource): bool => !preg_match('#^https?://#', $resource['url']) &&
                !str_starts_with($resource['url'], AdminerPaths::STATIC_URL) &&
                !str_starts_with($resource['url'], AdminerPaths::DESIGNS_URL),
        );

        Assert::isEmpty($outside, sprintf('Not loaded through the bundle: %s', implode(', ', array_column($outside, 'url'))));
    }

    #[Then('/^the (CoreShop adminer panel) should use the stylesheet "([^"]+)" as its design$/')]
    public function thePanelShouldUseTheStylesheetAsItsDesign(string $panel, string $url): void
    {
        $stylesheets = array_values(array_filter(
            $this->adminer->getResources($panel),
            static fn (array $resource): bool => 'stylesheet' === $resource['type'],
        ));

        Assert::notEmpty($stylesheets);
        $design = end($stylesheets);
        Assert::same($design['url'], $url, 'The last stylesheet of the page (the design) is "%s" instead of "%s".');
        Assert::same($design['status'], 200, sprintf('The design "%s" was answered with %%s.', $url));
    }

    #[Then('/^every stylesheet and script of the bundle in the (CoreShop adminer panel) should load$/')]
    public function everyStylesheetAndScriptOfTheBundleShouldLoad(string $panel): void
    {
        $failed = array_filter(
            $this->adminer->getResources($panel),
            static fn (array $resource): bool => str_starts_with($resource['url'], '/') && 200 !== $resource['status'],
        );

        Assert::isEmpty($failed, sprintf('Not loaded: %s', implode(', ', array_map(
            static fn (array $resource): string => sprintf('%s (%d)', $resource['url'], $resource['status']),
            $failed,
        ))));
    }

    #[Then('/^the main navigation should not offer Adminer$/')]
    public function theMainNavigationShouldNotOfferAdminer(): void
    {
        $this->mainNavigation->open();

        Assert::false($this->mainNavigation->hasEntry(['System', 'Adminer']), 'The main navigation offers "System > Adminer".');
    }

    #[Then('/^the (CoreShop adminer panel) should show "([^"]+)"$/')]
    public function thePanelShouldShow(string $panel, string $text): void
    {
        $shown = $this->adminer->getText($panel);

        Assert::contains($shown, $text, sprintf('The panel shows "%s".', mb_substr($shown, 0, 300)));
    }

    #[Then('/^the (CoreShop adminer panel) should not show Adminer$/')]
    public function thePanelShouldNotShowAdminer(string $panel): void
    {
        Assert::false($this->adminer->showsAdminer($panel), 'The panel shows a page of Adminer.');
    }

    /**
     * A GET request of the browser, with the session of the Studio login. The path is relative to the Adminer route.
     */
    #[When('/^the browser requests "([^"]*)" of Adminer$/')]
    public function theBrowserRequestsOfAdminer(string $path): void
    {
        $this->requested = AdminerPaths::ADMINER_URL . ('' === $path || str_starts_with($path, '?') ? $path : '/' . ltrim($path, '/'));
        $this->response = $this->adminer->request($this->requested);
    }

    #[Then('/^the answer should have the status (\d{3})$/')]
    public function theAnswerShouldHaveTheStatus(int $status): void
    {
        Assert::same($this->getResponse()['status'], $status, sprintf('%s was answered with %%s instead of %%s.', $this->requested));
    }

    /**
     * Columns `header` (lower case) and `value`: the exact value, `contains: <text>`, or `(none)` for a header that
     * must not be sent.
     */
    #[Then('/^the answer should have these headers:$/')]
    public function theAnswerShouldHaveTheseHeaders(TableNode $table): void
    {
        $headers = $this->getResponse()['headers'];
        $problems = [];

        foreach ($table->getColumnsHash() as $row) {
            $name = strtolower(trim($row['header']));
            $expected = trim($row['value']);
            $actual = $headers[$name] ?? null;

            $matches = match (true) {
                '(none)' === $expected => null === $actual,
                str_starts_with($expected, 'contains: ') => null !== $actual && str_contains($actual, substr($expected, 10)),
                default => $expected === $actual,
            };

            if (!$matches) {
                $problems[] = sprintf('  %s: %s (expected %s)', $name, $actual ?? '(none)', $expected);
            }
        }

        if ([] !== $problems) {
            throw new \RuntimeException(sprintf("%s was answered with other headers:\n%s", $this->requested, implode("\n", $problems)));
        }
    }

    /**
     * @return array{status: int, headers: array<string, string>}
     */
    private function getResponse(): array
    {
        Assert::notNull($this->response, 'The browser has not requested anything.');

        return $this->response;
    }

    /**
     * @param array<string, string> $row
     * @param array<int, string>    $columns
     *
     * @return array<string, string>
     */
    private static function sortedLike(array $row, array $columns): array
    {
        $sorted = [];

        foreach ($columns as $column) {
            if (\array_key_exists($column, $row)) {
                $sorted[$column] = $row[$column];
            }
        }

        return $sorted + $row;
    }

    /**
     * @return list<string>
     */
    private function databases(string $databases): array
    {
        return array_map(
            fn (string $database): string => self::PIMCORE_DATABASE === $database ? (string) $this->connection->getDatabase() : $database,
            $this->split($databases),
        );
    }

    /**
     * @return list<string>
     */
    private function split(string $list): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $list)), static fn (string $item): bool => '' !== $item));
    }
}
