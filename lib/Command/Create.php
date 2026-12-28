<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Command;

use NCU\Calendar\OnlineMeeting\Exceptions\OnlineMeetingException;
use NCU\Calendar\OnlineMeeting\MeetingDetails;
use OCA\CiscoMeetingServer\ConferenceProvider;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Create extends Command {
	public function __construct(
		private ConferenceProvider $provider,
		private IUserManager $userManager,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('integration_ciscomeetingserver:create')
			->setDescription('Create a coSpace as the calendar would and print its join link')
			->addArgument('user', InputArgument::REQUIRED, 'Organizer user id')
			->addArgument('title', InputArgument::REQUIRED, 'Meeting title');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$user = $this->userManager->get((string)$input->getArgument('user'));
		if ($user === null) {
			$output->writeln('<error>User not found</error>');
			return self::FAILURE;
		}

		try {
			$conference = $this->provider->createMeeting($user, new MeetingDetails((string)$input->getArgument('title')));
		} catch (OnlineMeetingException $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return self::FAILURE;
		}

		$output->writeln('coSpace: ' . $conference->id);
		$output->writeln('Link: ' . $conference->links[0]->uri);
		return self::SUCCESS;
	}
}
