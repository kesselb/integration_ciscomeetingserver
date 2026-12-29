<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Service;

use OCA\CiscoMeetingServer\Db\CoSpace;
use OCA\CiscoMeetingServer\Db\CoSpaceMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The coSpaces users created from Nextcloud
 */
class CoSpaceService {
	public function __construct(
		private CoSpaceMapper $mapper,
		private ITimeFactory $timeFactory,
	) {
	}

	/**
	 * @throws \Exception
	 */
	public function remember(string $userId, string $cospaceId, string $callId, string $name): void {
		$now = $this->timeFactory->getTime();
		$coSpace = new CoSpace();
		$coSpace->setUserId($userId);
		$coSpace->setCospaceId($cospaceId);
		$coSpace->setCallId($callId);
		$coSpace->setName($name);
		$coSpace->setCreatedAt($now);
		$coSpace->setLastUsedAt($now);
		$this->mapper->insert($coSpace);
	}

	/**
	 * @return list<CoSpace> most recently used first
	 */
	public function recent(string $userId, int $limit): array {
		return $this->mapper->findByUser($userId, $limit);
	}

	/**
	 * @throws DoesNotExistException if the user did not create this coSpace from Nextcloud
	 */
	public function find(string $userId, string $cospaceId): CoSpace {
		return $this->mapper->findForUser($userId, $cospaceId);
	}

	public function markUsed(CoSpace $coSpace): void {
		$coSpace->setLastUsedAt($this->timeFactory->getTime());
		$this->mapper->update($coSpace);
	}

	public function forget(CoSpace $coSpace): void {
		$this->mapper->delete($coSpace);
	}

	public function forgetCoSpace(string $cospaceId): void {
		$this->mapper->deleteByCospaceId($cospaceId);
	}

	public function forgetUser(string $userId): void {
		$this->mapper->deleteByUser($userId);
	}
}
