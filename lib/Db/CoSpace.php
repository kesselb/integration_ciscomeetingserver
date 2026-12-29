<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A coSpace created by a Nextcloud user
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getCospaceId()
 * @method void setCospaceId(string $cospaceId)
 * @method string getCallId()
 * @method void setCallId(string $callId)
 * @method string getName()
 * @method void setName(string $name)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getLastUsedAt()
 * @method void setLastUsedAt(int $lastUsedAt)
 */
class CoSpace extends Entity {
	protected string $userId = '';
	protected string $cospaceId = '';
	protected string $callId = '';
	protected string $name = '';
	protected int $createdAt = 0;
	protected int $lastUsedAt = 0;

	public function __construct() {
		$this->addType('userId', Types::STRING);
		$this->addType('cospaceId', Types::STRING);
		$this->addType('callId', Types::STRING);
		$this->addType('name', Types::STRING);
		$this->addType('createdAt', Types::BIGINT);
		$this->addType('lastUsedAt', Types::BIGINT);
	}
}
