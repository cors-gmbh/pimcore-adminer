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

namespace CORS\Bundle\AdminerBundle\Tests\Behat\Element;

use Behat\Mink\Session;
use CoreShop\Bundle\TestBundle\Element\Studio\PanelElementInterface;
use CoreShop\Bundle\TestBundle\Page\Studio\StudioInteractionTrait;
use Facebook\WebDriver\WebDriverBy;
use FriendsOfBehat\PageObjectExtension\Element\Element;

/**
 * Adminer inside the Studio widget of the bundle: the iframe in the widget's content. Every method switches into the
 * iframe, works there and switches back to Studio, so the kit's Studio steps keep working in between. Adminer is read
 * through scripts in the iframe's document (it has no test ids, its markup is its own).
 */
final class AdminerElement extends Element
{
    use StudioInteractionTrait;

    /**
     * @param array<string, mixed>|\ArrayAccess<string, mixed> $minkParameters
     */
    public function __construct(
        Session $session,
        private PanelElementInterface $panel,
        array|\ArrayAccess $minkParameters = [],
    ) {
        parent::__construct($session, $minkParameters);
    }

    /**
     * The text of the iframe's document once it has loaded, whatever it shows.
     */
    public function getText(string $panel): string
    {
        return $this->inFrame($panel, function (): string {
            $this->waitForDocument();

            return (string) $this->getWebDriver()->executeScript('return document.body ? document.body.innerText : "";');
        });
    }

    /**
     * Waits until Adminer shows a page behind its login (its login form submits itself, see PimcoreAdminerPlugin) and
     * returns what identifies it: the heading, the database the menu has selected, the databases it offers and
     * whether a login form is shown.
     *
     * @return array{heading: string, database: string, databases: list<string>, login: bool, url: string}
     */
    public function getPage(string $panel): array
    {
        return $this->inFrame($panel, function (): array {
            $this->waitForAdminer();

            /** @var array{heading: string, database: string, databases: list<string>, login: bool, url: string} $page */
            $page = $this->getWebDriver()->executeScript(
                <<<'JS'
                    const select = document.querySelector('#dbs select[name="db"]');

                    return {
                        heading: (document.querySelector('#content h2') || { innerText: '' }).innerText.trim(),
                        database: select ? select.value : '',
                        databases: select ? Array.from(select.options).map((option) => option.value).filter((value) => '' !== value) : [],
                        login: null !== document.querySelector('input[name="auth[password]"]'),
                        url: location.pathname + location.search,
                    };
                    JS,
            );

            return $page;
        });
    }

    /**
     * Whether the iframe shows a page of Adminer at all (its menu), once its document has loaded.
     */
    public function showsAdminer(string $panel): bool
    {
        return $this->inFrame($panel, function (): bool {
            $this->waitForDocument();

            return (bool) $this->getWebDriver()->executeScript('return null !== document.querySelector("#menu");');
        });
    }

    /**
     * @return list<string>
     */
    public function getTables(string $panel): array
    {
        return $this->inFrame($panel, function (): array {
            $this->waitForAdminer();

            /** @var list<string> $tables */
            $tables = $this->getWebDriver()->executeScript(
                'return Array.from(document.querySelectorAll("#tables a.structure")).map((link) => link.innerText.trim());',
            );

            return $tables;
        });
    }

    /**
     * Follows the "select" link of the table in Adminer's menu.
     */
    public function selectTable(string $panel, string $table): void
    {
        $this->inFrame($panel, function () use ($table): void {
            $this->waitForAdminer();
            $this->followLink(sprintf('#tables a.select[href$="select=%s"]', rawurlencode($table)));
        });
    }

    /**
     * Rows of Adminer's data table (the select page): column name => value.
     *
     * @return list<array<string, string>>
     */
    public function getSelectedRows(string $panel): array
    {
        return $this->inFrame($panel, function (): array {
            $this->waitForAdminer();

            /** @var list<array<string, string>> $rows */
            $rows = $this->getWebDriver()->executeScript(
                <<<'JS'
                    // The cells name their column: th id "th[<column>]", td id "val[<row>][<column>]". floatThead
                    // (AdminerPlugins) moves the head into a table of its own, so the cells are looked up by id.
                    const column = (id) => id.slice(id.lastIndexOf('[') + 1, -1);
                    const table = document.querySelector('#table');

                    if (!table) {
                        return [];
                    }

                    return Array.from(table.querySelectorAll('tbody tr')).map((tr) => {
                        const row = {};
                        Array.from(tr.querySelectorAll('td[id^="val["]')).forEach((td) => { row[column(td.id)] = td.innerText.trim(); });

                        return row;
                    });
                    JS,
            );

            return $rows;
        });
    }

    /**
     * Opens "SQL command" through the link of Adminer's menu, types the query into its textarea and executes it.
     */
    public function executeSql(string $panel, string $query): void
    {
        $this->inFrame($panel, function () use ($query): void {
            $this->waitForAdminer();

            if (null === $this->getWebDriver()->executeScript('return document.querySelector("textarea[name=query]");')) {
                $this->followLink('a[href$="&sql="]');
            }

            $textarea = $this->getWebDriver()->findElement(WebDriverBy::cssSelector('textarea[name="query"]'));
            $textarea->clear();
            $textarea->sendKeys($query);

            $this->markDocument();
            $this->getWebDriver()->findElement(WebDriverBy::cssSelector('#form input[type="submit"]'))->click();
            $this->waitForNewDocument();
            $this->waitForAdminer();
        });
    }

    /**
     * What the SQL command page shows after the execution: the messages, the errors and the rows of the last result
     * (column name => value).
     *
     * @return array{messages: list<string>, errors: list<string>, rows: list<array<string, string>>}
     */
    public function getSqlResult(string $panel): array
    {
        return $this->inFrame($panel, function (): array {
            $this->waitForAdminer();

            /** @var array{messages: list<string>, errors: list<string>, rows: list<array<string, string>>} $result */
            $result = $this->getWebDriver()->executeScript(
                <<<'JS'
                    const texts = (selector) => Array.from(document.querySelectorAll(selector)).map((node) => node.innerText.trim());
                    // The result of the last command; the EXPLAIN of a SELECT follows it in a hidden div.explain.
                    const tables = Array.from(document.querySelectorAll('#content table.nowrap')).filter((table) => !table.closest('.explain'));
                    const table = tables.length ? tables[tables.length - 1] : null;
                    let rows = [];

                    if (table) {
                        // floatThead (AdminerPlugins) moves the head of the first table into a container next to it and
                        // leaves a row of empty cells behind
                        const container = table.parentElement.querySelector('.floatThead-container');
                        const head = container && container.querySelector('thead') ? container : table;
                        const columns = Array.from(head.querySelectorAll('thead tr')).map((tr) => Array.from(tr.querySelectorAll('th')).map((th) => th.textContent.trim()))
                            .find((cells) => cells.some((cell) => '' !== cell)) || [];
                        rows = Array.from(table.querySelectorAll('tbody tr')).map((tr) => {
                            const row = {};
                            Array.from(tr.querySelectorAll('td')).forEach((td, index) => { row[columns[index]] = td.innerText.trim(); });

                            return row;
                        });
                    }

                    return { messages: texts('#content .message'), errors: texts('#content .error'), rows };
                    JS,
            );

            return $result;
        });
    }

    /**
     * The table and column suggestions next to the textarea of "SQL command" (AdminerPlugins::head()): without a
     * table the entries of the first list (tables and SQL keywords), with a table the entries after clicking it.
     *
     * @return list<string>
     */
    public function getSqlSuggestions(string $panel, ?string $table = null): array
    {
        return $this->inFrame($panel, function () use ($table): array {
            $this->waitForAdminer();

            if (null === $this->getWebDriver()->executeScript('return document.querySelector("textarea[name=query]");')) {
                $this->followLink('a[href$="&sql="]');
                $this->waitForAdminer();
            }

            $this->waitUntil(
                fn (): bool => (bool) $this->getWebDriver()->executeScript('return null !== document.querySelector("#suggest_tablefields dd");'),
                'Adminer shows no table suggestions next to the SQL command',
            );

            if (null !== $table) {
                $this->getWebDriver()->executeScript(
                    'Array.from(document.querySelectorAll("#suggest_tablefields a[data-table]")).find((link) => link.textContent === arguments[0]).click();',
                    [$table],
                );
            }

            /** @var list<string> $suggestions */
            $suggestions = $this->getWebDriver()->executeScript(
                'return Array.from(document.querySelectorAll("#suggest_tablefields dt, #suggest_tablefields dd")).map((node) => (node.tagName === "DT" ? "# " : "") + node.textContent.trim());',
            );

            return $suggestions;
        });
    }

    /**
     * The stylesheets and scripts of Adminer's page as its markup references them, and how the browser loaded the ones
     * of the same origin (status of a request from the iframe, with its cookies).
     *
     * @return list<array{type: string, url: string, status: int}>
     */
    public function getResources(string $panel): array
    {
        return $this->inFrame($panel, function (): array {
            $this->waitForAdminer();

            /** @var list<array{type: string, url: string, status: int}> $resources */
            $resources = $this->getWebDriver()->executeAsyncScript(
                <<<'JS'
                    const done = arguments[arguments.length - 1];
                    const resources = [
                        ...Array.from(document.querySelectorAll('link[rel="stylesheet"]')).map((link) => ({ type: 'stylesheet', url: link.getAttribute('href') })),
                        ...Array.from(document.querySelectorAll('script[src]')).map((script) => ({ type: 'script', url: script.getAttribute('src') })),
                    ];

                    Promise.all(resources.map((resource) => {
                        if (!resource.url.startsWith('/')) {
                            return Promise.resolve({ ...resource, status: 0 });
                        }

                        return fetch(resource.url, { credentials: 'same-origin' })
                            .then((response) => ({ ...resource, status: response.status }))
                            .catch(() => ({ ...resource, status: -1 }));
                    })).then(done);
                    JS,
            );

            return $resources;
        });
    }

    /**
     * A GET request from the browser (Studio's window, with its cookies): status and headers of the answer.
     *
     * @return array{status: int, headers: array<string, string>}
     */
    public function request(string $url): array
    {
        $this->getWebDriver()->switchTo()->defaultContent();

        /** @var array{status: int, headers: array<string, string>} $response */
        $response = $this->getWebDriver()->executeAsyncScript(
            <<<'JS'
                const [url, done] = arguments;

                fetch(url, { credentials: 'same-origin', redirect: 'manual' })
                    .then((response) => done({ status: response.status, headers: Object.fromEntries(response.headers.entries()) }))
                    .catch((error) => done({ status: 0, headers: { error: String(error) } }));
                JS,
            [$url],
        );

        return $response;
    }

    /**
     * @template T
     *
     * @param callable(): T $action
     *
     * @return T
     */
    private function inFrame(string $panel, callable $action): mixed
    {
        $webDriver = $this->getWebDriver();
        $webDriver->switchTo()->defaultContent();

        $frame = $this->waitForVisible('css', 'iframe[title="Adminer"]', $this->panel->getWidget($panel));
        $webDriver->switchTo()->frame($this->webElement($frame));

        try {
            return $action();
        } finally {
            $webDriver->switchTo()->defaultContent();
        }
    }

    private function waitForDocument(): void
    {
        $this->waitUntil(
            fn (): bool => (bool) $this->getWebDriver()->executeScript(
                'return "complete" === document.readyState && "about:blank" !== location.href && null !== document.body;',
            ),
            'The document in the Adminer widget did not finish loading',
        );
    }

    /**
     * Adminer is ready when it shows a page with its menu and no login form: the login form of the first request
     * submits itself on DOMContentLoaded and is followed by a redirect.
     */
    private function waitForAdminer(): void
    {
        $this->waitUntil(
            fn (): bool => (bool) $this->getWebDriver()->executeScript(
                <<<'JS'
                    return 'complete' === document.readyState
                        && null !== document.querySelector('#menu')
                        && null !== document.querySelector('#content h2')
                        && null === document.querySelector('input[name="auth[password]"]');
                    JS,
            ),
            sprintf('Adminer did not show a page behind its login (it shows: "%s")', $this->describeFrame()),
        );
    }

    private function followLink(string $selector): void
    {
        $this->markDocument();
        $this->getWebDriver()->findElement(WebDriverBy::cssSelector($selector))->click();
        $this->waitForNewDocument();
    }

    private function markDocument(): void
    {
        $this->getWebDriver()->executeScript('window.behatAdminerDocument = true;');
    }

    private function waitForNewDocument(): void
    {
        $this->waitUntil(
            fn (): bool => (bool) $this->getWebDriver()->executeScript(
                'return undefined === window.behatAdminerDocument && "complete" === document.readyState;',
            ),
            'Adminer did not load the next page',
        );
    }

    private function describeFrame(): string
    {
        try {
            $text = (string) $this->getWebDriver()->executeScript('return document.body ? document.body.innerText : "";');
        } catch (\Throwable $exception) {
            return $exception->getMessage();
        }

        return mb_substr(preg_replace('/\s+/', ' ', $text) ?? '', 0, 300);
    }
}
