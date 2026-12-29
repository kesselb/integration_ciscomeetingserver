<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer;

use NCU\Calendar\OnlineMeeting\Exceptions\OnlineMeetingException;
use NCU\Calendar\OnlineMeeting\ExistingMeeting;
use NCU\Calendar\OnlineMeeting\IExistingMeetingProvider;
use NCU\Calendar\OnlineMeeting\IMeetingPresetProvider;
use NCU\Calendar\OnlineMeeting\JoinLink;
use NCU\Calendar\OnlineMeeting\MeetingDetails;
use NCU\Calendar\OnlineMeeting\MeetingFeature;
use NCU\Calendar\OnlineMeeting\MeetingPreset;
use NCU\Calendar\OnlineMeeting\MeetingVisibility;
use NCU\Calendar\OnlineMeeting\OnlineMeeting;
use OCA\CiscoMeetingServer\AppInfo\Application;
use OCA\CiscoMeetingServer\Db\Room;
use OCA\CiscoMeetingServer\Db\RoomMapper;
use OCA\CiscoMeetingServer\Service\CallBridgeClient;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Services\IAppConfig;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use Psr\Log\LoggerInterface;

/**
 * @psalm-import-type Connection from CallBridgeClient
 * @psalm-type Preset = array{id: non-empty-string, name: non-empty-string, description: string, visibility: ?MeetingVisibility, callProfile: string, callLegProfile: string}
 */
class ConferenceProvider implements IExistingMeetingProvider, IMeetingPresetProvider {
	public const ID = 'ciscomeetingserver';
	private const ROOM_LIMIT = 50;

	public function __construct(
		private IAppConfig $appConfig,
		private CallBridgeClient $client,
		private IL10N $l10n,
		private IURLGenerator $urlGenerator,
		private LoggerInterface $logger,
		private RoomMapper $roomMapper,
		private ITimeFactory $timeFactory,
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

	public function createMeeting(IUser $organizer, MeetingDetails $details): OnlineMeeting {
		$connection = $this->client->savedConnection();
		$name = mb_substr($details->title, 0, 200);
		$params = ['name' => $name, 'requireCallId' => 'true'];
		if ($details->preset !== null) {
			$preset = $this->presets()[$details->preset] ?? throw new OnlineMeetingException(
				'Unknown preset ' . $details->preset,
				$this->l10n->t('This kind of meeting is not available anymore.'),
			);
			$params += array_filter(['callProfile' => $preset['callProfile'], 'callLegProfile' => $preset['callLegProfile']]);
		}
		try {
			$response = $this->client->post($connection, 'coSpaces', $params);
			// The Location header is the only place the new coSpace's id is returned
			$id = basename($response->getHeader('Location'));
			if ($id === '' || $id === '.') {
				throw new \RuntimeException('No coSpace id in the Location header');
			}

			$conference = $this->conference($connection, $id);
		} catch (\Exception $e) {
			$this->logger->error('Could not create a coSpace on Cisco Meeting Server', ['exception' => $e]);
			throw new OnlineMeetingException(
				$e->getMessage(),
				$this->l10n->t('Could not create a meeting on Cisco Meeting Server. Please try again later or contact your administrator.'),
				previous: $e,
			);
		}

		$now = $this->timeFactory->getTime();
		$room = new Room();
		$room->setUserId($organizer->getUID());
		$room->setCospaceId($id);
		$room->setName($name);
		$room->setCreatedAt($now);
		$room->setLastUsedAt($now);
		try {
			$this->roomMapper->insert($room);
		} catch (\Exception $e) {
			$this->logger->error('Could not remember coSpace ' . $id, ['exception' => $e]);
		}

		return $conference;
	}

	public function getPresets(IUser $user): array {
		return array_values(array_map(
			static fn (array $preset): MeetingPreset => new MeetingPreset($preset['id'], $preset['name'], $preset['description'], $preset['visibility']),
			$this->presets(),
		));
	}

	/**
	 * @return array<non-empty-string, Preset>
	 */
	private function presets(): array {
		$presets = [];
		foreach ($this->appConfig->getAppValueArray(ConfigLexicon::PRESETS) as $preset) {
			$id = $preset['id'] ?? null;
			$name = $preset['name'] ?? null;
			if (!is_string($id) || $id === '' || !is_string($name) || $name === '') {
				continue;
			}
			$visibility = $preset['visibility'] ?? null;
			$presets[$id] = [
				'id' => $id,
				'name' => $name,
				'description' => (string)($preset['description'] ?? ''),
				'visibility' => is_string($visibility) ? MeetingVisibility::tryFrom($visibility) : null,
				'callProfile' => (string)($preset['callProfile'] ?? ''),
				'callLegProfile' => (string)($preset['callLegProfile'] ?? ''),
			];
		}
		return $presets;
	}

	public function getMeetings(IUser $user): array {
		return array_map(
			static fn (Room $room): ExistingMeeting => new ExistingMeeting($room->getCospaceId(), $room->getName()),
			$this->roomMapper->findByUser($user->getUID(), self::ROOM_LIMIT),
		);
	}

	public function getMeeting(IUser $user, string $meetingId): OnlineMeeting {
		try {
			$room = $this->roomMapper->findForUser($user->getUID(), $meetingId);
		} catch (DoesNotExistException) {
			throw new OnlineMeetingException('Unknown coSpace ' . $meetingId, $this->l10n->t('This meeting does not exist anymore.'));
		}

		try {
			$conference = $this->conference($this->client->savedConnection(), $meetingId);
		} catch (\Exception $e) {
			if ($e->getCode() === 404) {
				$this->roomMapper->delete($room);
				throw new OnlineMeetingException($e->getMessage(), $this->l10n->t('This meeting does not exist anymore.'), previous: $e);
			}
			$this->logger->error('Could not load coSpace ' . $meetingId . ' from Cisco Meeting Server', ['exception' => $e]);
			throw new OnlineMeetingException(
				$e->getMessage(),
				$this->l10n->t('Could not load the meeting from Cisco Meeting Server. Please try again later or contact your administrator.'),
				previous: $e,
			);
		}

		$room->setLastUsedAt($this->timeFactory->getTime());
		$this->roomMapper->update($room);
		return $conference;
	}

	/**
	 * @param Connection $connection
	 * @throws \Exception
	 */
	private function conference(array $connection, string $id): OnlineMeeting {
		$coSpace = $this->client->get($connection, 'coSpaces/' . rawurlencode($id));
		$callId = (string)$coSpace->callId;
		$secret = (string)$coSpace->secret;
		if ($callId === '' || $secret === '') {
			throw new \RuntimeException('coSpace ' . $id . ' has no callId or secret');
		}

		$uri = $this->webBridgeUrl() . '/meeting/' . rawurlencode($callId) . '?secret=' . rawurlencode($secret);
		return new OnlineMeeting($id, [
			new JoinLink($uri, $this->getName(), [MeetingFeature::AUDIO, MeetingFeature::VIDEO, MeetingFeature::SCREEN]),
		]);
	}

	private function webBridgeUrl(): string {
		return rtrim($this->appConfig->getAppValueString(ConfigLexicon::WEB_BRIDGE_URL), '/');
	}
}
