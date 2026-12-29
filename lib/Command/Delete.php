<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Command;

use OCA\CiscoMeetingServer\Service\CallBridgeClient;
use OCA\CiscoMeetingServer\Service\CoSpaceService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Delete extends Command {
	public function __construct(
		private CallBridgeClient $client,
		private CoSpaceService $coSpaceService,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('integration_ciscomeetingserver:delete')
			->setDescription('Delete a coSpace')
			->addArgument('id', InputArgument::REQUIRED, 'coSpace id');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$id = (string)$input->getArgument('id');
		try {
			$this->client->delete($this->client->savedConnection(), 'coSpaces/' . rawurlencode($id));
		} catch (\Exception $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return self::FAILURE;
		}

		$this->coSpaceService->forgetCoSpace($id);
		$output->writeln('Deleted coSpace ' . $id);
		return self::SUCCESS;
	}
}
