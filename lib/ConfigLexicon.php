<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer;

use OCP\Config\Lexicon\Entry;
use OCP\Config\Lexicon\ILexicon;
use OCP\Config\Lexicon\Strictness;
use OCP\Config\ValueType;
use OCP\IAppConfig;

class ConfigLexicon implements ILexicon {
	public const ENABLED = 'conferences_enabled';
	public const API_URL = 'api_url';
	public const API_USER = 'api_user';
	public const API_PASSWORD = 'api_password';
	public const WEB_BRIDGE_URL = 'web_bridge_url';
	public const VERIFY_TLS = 'verify_tls';
	public const ALLOW_LOCAL_ADDRESS = 'allow_local_address';
	public const DISPLAY_NAME = 'display_name';
	public const PRESETS = 'presets';

	public function getStrictness(): Strictness {
		return Strictness::NOTICE;
	}

	public function getAppConfigs(): array {
		return [
			new Entry(self::ENABLED, ValueType::BOOL, false, 'Offer Cisco Meeting Server meetings in the calendar'),
			new Entry(self::API_URL, ValueType::STRING, '', 'Base URL of the Call Bridge API, e.g. https://cms.example.com:445'),
			new Entry(self::API_USER, ValueType::STRING, '', 'API user created with "user add <name> api" on the MMP', lazy: true),
			new Entry(self::API_PASSWORD, ValueType::STRING, '', 'Password of the API user', lazy: true, flags: IAppConfig::FLAG_SENSITIVE),
			new Entry(self::WEB_BRIDGE_URL, ValueType::STRING, '', 'Base URL of the web app guests join from, e.g. https://join.example.com'),
			new Entry(self::DISPLAY_NAME, ValueType::STRING, '', 'Name users see in the calendar, empty for "Cisco Meeting Server"'),
			new Entry(self::PRESETS, ValueType::ARRAY, [], 'Kinds of meetings users can pick from, see the README'),
			new Entry(self::VERIFY_TLS, ValueType::BOOL, true, 'Verify the TLS certificate of the Call Bridge API', lazy: true),
			new Entry(self::ALLOW_LOCAL_ADDRESS, ValueType::BOOL, false, 'Allow the Call Bridge API on a local or private network address', lazy: true),
		];
	}

	public function getUserConfigs(): array {
		return [];
	}
}
