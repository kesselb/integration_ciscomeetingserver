<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Service;

use OCA\CiscoMeetingServer\Db\Room;
use OCA\CiscoMeetingServer\Db\RoomMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The coSpaces users created from Nextcloud
 */
class CoSpaceService {
	public function __construct(
		private RoomMapper $mapper,
		private ITimeFactory $timeFactory,
	) {
	}

	/**
	 * @throws \Exception
	 */
	public function remember(string $userId, string $cospaceId, string $name): void {
		$now = $this->timeFactory->getTime();
		$room = new Room();
		$room->setUserId($userId);
		$room->setCospaceId($cospaceId);
		$room->setName($name);
		$room->setCreatedAt($now);
		$room->setLastUsedAt($now);
		$this->mapper->insert($room);
	}

	/**
	 * @return list<Room> most recently used first
	 */
	public function recent(string $userId, int $limit): array {
		return $this->mapper->findByUser($userId, $limit);
	}

	/**
	 * @throws DoesNotExistException if the user did not create this coSpace from Nextcloud
	 */
	public function find(string $userId, string $cospaceId): Room {
		return $this->mapper->findForUser($userId, $cospaceId);
	}

	public function markUsed(Room $room): void {
		$room->setLastUsedAt($this->timeFactory->getTime());
		$this->mapper->update($room);
	}

	public function forget(Room $room): void {
		$this->mapper->delete($room);
	}

	public function forgetCoSpace(string $cospaceId): void {
		$this->mapper->deleteByCospaceId($cospaceId);
	}

	public function forgetUser(string $userId): void {
		$this->mapper->deleteByUser($userId);
	}
}
