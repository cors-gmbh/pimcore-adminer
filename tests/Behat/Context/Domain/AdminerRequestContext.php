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

namespace CORS\Bundle\AdminerBundle\Tests\Behat\Context\Domain;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use CoreShop\Bundle\TestBundle\Context\Setup\StudioUserContext;
use CORS\Bundle\AdminerBundle\lib\Pim\AdminerPaths;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Webmozart\Assert\Assert;

/**
 * Requests to the routes of the bundle, handled by the HTTP kernel of the test app in the Behat process (firewall,
 * access control, routing, controller, response): no web server, no browser.
 *
 * A login goes through Studio's own login endpoint, the following requests carry its session cookie, exactly as the
 * iframe of the Studio widget does. Paths are relative to the bundle's route `/pimcore-studio/api/cors-adminer/adminer`.
 *
 * Only requests that do not run Adminer itself belong here: Adminer sends its headers with header(), keeps its state in
 * a native PHP session and ends its login page and its redirects with exit, none of which works inside the Behat
 * process. The Adminer page of an admin is covered by the Studio profile, against the lane's web server. Should a request
 * here run Adminer after all (the access check let it through), Adminer's exit would end the Behat process with status
 * 0 in the middle of the run: a shutdown function turns that into a failure (status 1) that names the request.
 */
final class AdminerRequestContext implements Context
{
    /**
     * @var array<string, string>
     */
    private array $cookies = [];

    private ?Response $response = null;

    private string $requested = '';

    /**
     * The request the kernel of this process is handling right now, for the shutdown function.
     */
    private static ?string $handling = null;

    private static bool $guarded = false;

    public function __construct(
        private KernelInterface $kernel,
    ) {
        if (!self::$guarded) {
            self::$guarded = true;
            register_shutdown_function(static function (): void {
                if (null === self::$handling) {
                    return;
                }

                fwrite(\STDERR, sprintf(
                    "\nThe Behat process ended while the kernel handled %s: the request ran Adminer, which ends with exit.\n",
                    self::$handling,
                ));

                exit(1);
            });
        }
    }

    /**
     * The user comes from the kit's StudioUserContext (`there is a Pimcore Studio user "x"`), which gives every user
     * the same password.
     */
    #[Given('/^I am logged in to Studio as "([^"]+)"$/')]
    public function iAmLoggedInToStudioAs(string $username): void
    {
        $response = $this->send(Request::create(
            '/pimcore-studio/api/login',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode(['username' => $username, 'password' => StudioUserContext::PASSWORD], \JSON_THROW_ON_ERROR),
        ));

        Assert::same(
            $response->getStatusCode(),
            200,
            sprintf('The Studio login of "%s" failed with status %%s: %s', $username, str_replace('%', '%%', (string) $response->getContent())),
        );
        Assert::notEmpty($this->cookies, 'The Studio login set no session cookie.');
    }

    #[When('/^I request "([^"]*)" of Adminer$/')]
    public function iRequestOfAdminer(string $path): void
    {
        $this->response = $this->request($path);
    }

    #[Then('/^the response should have the status (\d{3})$/')]
    public function theResponseShouldHaveTheStatus(int $status): void
    {
        Assert::same(
            $this->getResponse()->getStatusCode(),
            $status,
            sprintf('%s was answered with %%s instead of %%s: %s', $this->requested, $this->excerpt($this->getResponse())),
        );
    }

    #[Then('/^the response should say "([^"]+)"$/')]
    public function theResponseShouldSay(string $text): void
    {
        Assert::contains((string) $this->getResponse()->getContent(), $text);
    }

    /**
     * Columns `path` (relative to the Adminer route), `status` and `content type` (empty: not checked). A served file
     * has to be exactly the file of the installed vrana/adminer package the column `file` names (relative to the
     * package); every other answer must not carry the content of any file.
     */
    #[Then('/^Adminer should answer these requests:$/')]
    public function adminerShouldAnswerTheseRequests(TableNode $table): void
    {
        $problems = [];

        foreach ($table->getColumnsHash() as $row) {
            $path = trim($row['path']);
            $response = $this->request($path);
            $status = (int) $row['status'];
            $contentType = trim($row['content type'] ?? '');
            $file = trim($row['file'] ?? '');

            if ($status !== $response->getStatusCode()) {
                $problems[] = sprintf('  %s => %d instead of %d: %s', $path, $response->getStatusCode(), $status, $this->excerpt($response));

                continue;
            }

            if ('' !== $contentType && $contentType !== $response->headers->get('Content-Type')) {
                $problems[] = sprintf('  %s => content type "%s" instead of "%s"', $path, (string) $response->headers->get('Content-Type'), $contentType);
            }

            if ('' !== $file) {
                $expected = file_get_contents(AdminerPaths::home() . '/' . $file);
                Assert::string($expected, sprintf('There is no file "%s" in vrana/adminer.', $file));

                if ($expected !== $response->getContent()) {
                    $problems[] = sprintf('  %s => not the content of %s', $path, $file);
                }
            }
        }

        // Not through Assert: the excerpts may contain "%", which its messages pass to sprintf().
        if ([] !== $problems) {
            throw new \RuntimeException(sprintf("These requests were not answered as expected:\n%s", implode("\n", $problems)));
        }
    }

    private function request(string $path): Response
    {
        $this->requested = AdminerPaths::ADMINER_URL . ('' === $path || str_starts_with($path, '?') ? $path : '/' . ltrim($path, '/'));

        return $this->send(Request::create($this->requested, 'GET', cookies: $this->cookies, server: ['HTTP_ACCEPT' => 'text/html']));
    }

    private function send(Request $request): Response
    {
        $request->server->set('REMOTE_ADDR', '192.0.2.1');

        self::$handling = sprintf('%s %s', $request->getMethod(), $request->getRequestUri());

        try {
            $response = $this->kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, true);

            if ($this->kernel instanceof TerminableInterface) {
                $this->kernel->terminate($request, $response);
            }
        } finally {
            self::$handling = null;
        }

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
            }
        }

        return $response;
    }

    private function getResponse(): Response
    {
        Assert::notNull($this->response, 'No request has been sent.');

        return $this->response;
    }

    private function excerpt(Response $response): string
    {
        return mb_substr(preg_replace('/\s+/', ' ', (string) $response->getContent()) ?? '', 0, 300);
    }
}
