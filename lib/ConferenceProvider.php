<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer;

use NCU\Calendar\Conference\Conference;
use NCU\Calendar\Conference\ConferenceDetails;
use NCU\Calendar\Conference\ConferenceFeature;
use NCU\Calendar\Conference\ConferenceLink;
use NCU\Calendar\Conference\Exceptions\ConferenceException;
use NCU\Calendar\Conference\IConferenceProvider;
use OCA\CiscoMeetingServer\AppInfo\Application;
use OCA\CiscoMeetingServer\Service\CallBridgeClient;
use OCP\AppFramework\Services\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use Psr\Log\LoggerInterface;

class ConferenceProvider implements IConferenceProvider {
	public const ID = 'ciscomeetingserver';

	public function __construct(
		private IAppConfig $appConfig,
		private CallBridgeClient $client,
		private IL10N $l10n,
		private IURLGenerator $urlGenerator,
		private LoggerInterface $logger,
	) {
	}

	public function getId(): string {
		return self::ID;
	}

	public function getName(): string {
		$name = $this->appConfig->getAppValueString(ConfigLexicon::DISPLAY_NAME);
		return $name !== '' ? $name : 'Cisco Meeting Server';
	}

	public function getIconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg'));
	}

	public function isAvailableForUser(IUser $user): bool {
		return $this->appConfig->getAppValueBool(ConfigLexicon::ENABLED)
			&& $this->appConfig->getAppValueString(ConfigLexicon::API_URL) !== ''
			&& $this->webBridgeUrl() !== '';
	}

	public function createConference(IUser $organizer, ConferenceDetails $details): Conference {
		$connection = $this->client->savedConnection();
		try {
			$response = $this->client->post($connection, 'coSpaces', [
				'name' => mb_substr($details->title, 0, 200),
				'requireCallId' => 'true',
			]);
			// The Location header is the only place the new coSpace's id is returned
			$id = basename($response->getHeader('Location'));
			if ($id === '' || $id === '.') {
				throw new \RuntimeException('No coSpace id in the Location header');
			}

			$coSpace = $this->client->get($connection, 'coSpaces/' . rawurlencode($id));
			$callId = (string)$coSpace->callId;
			$secret = (string)$coSpace->secret;
			if ($callId === '' || $secret === '') {
				throw new \RuntimeException('coSpace ' . $id . ' has no callId or secret');
			}
		} catch (\Exception $e) {
			$this->logger->error('Could not create a coSpace on Cisco Meeting Server', ['exception' => $e]);
			throw new ConferenceException(
				$e->getMessage(),
				$this->l10n->t('Could not create a meeting on Cisco Meeting Server. Please try again later or contact your administrator.'),
				previous: $e,
			);
		}

		$uri = $this->webBridgeUrl() . '/meeting/' . rawurlencode($callId) . '?secret=' . rawurlencode($secret);
		return new Conference($id, [
			new ConferenceLink($uri, $this->getName(), [ConferenceFeature::AUDIO, ConferenceFeature::VIDEO, ConferenceFeature::SCREEN]),
		]);
	}

	private function webBridgeUrl(): string {
		return rtrim($this->appConfig->getAppValueString(ConfigLexicon::WEB_BRIDGE_URL), '/');
	}
}
