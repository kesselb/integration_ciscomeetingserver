<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Command;

use OCA\CiscoMeetingServer\Service\CallBridgeClient;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Test extends Command {
	public function __construct(
		private CallBridgeClient $client,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('integration_ciscomeetingserver:test')
			->setDescription('Check the connection to the Call Bridge API with the saved settings');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			$status = $this->client->get($this->client->savedConnection(), 'system/status');
		} catch (\Exception $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return self::FAILURE;
		}

		$output->writeln('Connected to Cisco Meeting Server ' . $status->softwareVersion);
		return self::SUCCESS;
	}
}
