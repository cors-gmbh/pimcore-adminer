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

namespace CORS\Bundle\AdminerBundle\Tests\Behat\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Stands in for CoreShop's installer in the test environment only. The Behat workflow of cors-gmbh/shared-workflows
 * runs "bin/console coreshop:install" unconditionally, but this test app does not register CoreShop's core bundle: it
 * needs nothing of CoreShop but the testing kit (CoreShopTestBundle), see docs/running-the-tests.md. Remove this
 * command once the workflow can skip the CoreShop install.
 */
#[AsCommand(
    name: 'coreshop:install',
    description: 'Placeholder of the Behat test app: CoreShop is not installed, there is nothing to do',
)]
final class CoreShopInstallPlaceholderCommand extends Command
{
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('CoreShop is not part of this test app, nothing to install (see docs/running-the-tests.md).');

        return Command::SUCCESS;
    }
}
