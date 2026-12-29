<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Service;

use OCA\CiscoMeetingServer\ConfigLexicon;
use OCP\AppFramework\Services\IAppConfig;

/**
 * @psalm-type Preset = array{id: non-empty-string, name: non-empty-string, description: string, callProfile: string, callLegProfile: string}
 */
class PresetStore {
	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	/**
	 * @return array<non-empty-string, Preset> in the configured order, keyed by id
	 */
	public function all(): array {
		$presets = [];
		foreach ($this->appConfig->getAppValueArray(ConfigLexicon::PRESETS) as $preset) {
			$id = $preset['id'] ?? null;
			$name = $preset['name'] ?? null;
			if (!is_string($id) || $id === '' || !is_string($name) || $name === '') {
				continue;
			}
			$presets[$id] = [
				'id' => $id,
				'name' => $name,
				'description' => (string)($preset['description'] ?? ''),
				'callProfile' => (string)($preset['callProfile'] ?? ''),
				'callLegProfile' => (string)($preset['callLegProfile'] ?? ''),
			];
		}
		return $presets;
	}

	/**
	 * @param list<Preset> $presets
	 */
	public function save(array $presets): void {
		$this->appConfig->setAppValueArray(ConfigLexicon::PRESETS, $presets);
	}
}
