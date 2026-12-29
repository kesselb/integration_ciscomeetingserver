<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Controller;

use OCA\CiscoMeetingServer\AppInfo\Application;
use OCA\CiscoMeetingServer\ConfigLexicon;
use OCA\CiscoMeetingServer\Service\CallBridgeClient;
use OCA\CiscoMeetingServer\Service\PresetStore;
use OCA\CiscoMeetingServer\Settings\Admin;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\AppFramework\Services\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;

/**
 * @psalm-import-type Connection from CallBridgeClient
 * @psalm-import-type Preset from PresetStore
 */
class SettingsController extends OCSController {
	private const DISPLAY_NAME_MAX_LENGTH = 64;
	private const PRESET_NAME_MAX_LENGTH = 64;
	private const PRESET_DESCRIPTION_MAX_LENGTH = 200;
	private const PROFILE_LIMIT = 100;

	public function __construct(
		IRequest $request,
		private IAppConfig $appConfig,
		private CallBridgeClient $client,
		private IL10N $l10n,
		private PresetStore $presetStore,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Save the connection settings
	 *
	 * @param string $apiUrl Base URL of the Call Bridge API
	 * @param string $apiUser API user
	 * @param string|null $apiPassword Password of the API user, null to keep the saved one unless the URL changes
	 * @param string $webBridgeUrl Base URL of the web app
	 * @param bool $verifyTls Verify the TLS certificate of the Call Bridge API
	 * @param bool $enabled Offer meetings in the calendar
	 * @param string $displayName Name users see in the calendar, empty for the default
	 * @param bool $allowLocalAddress Allow the Call Bridge API on a local or private network address
	 */
	#[ApiRoute(verb: 'PUT', url: '/settings')]
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function save(string $apiUrl, string $apiUser, #[\SensitiveParameter] ?string $apiPassword, string $webBridgeUrl, bool $verifyTls, bool $enabled, string $displayName = '', bool $allowLocalAddress = false): DataResponse {
		if (!$this->isValidUrl($apiUrl) || !$this->isValidUrl($webBridgeUrl)) {
			return new DataResponse(['message' => $this->l10n->t('Please enter valid http(s) URLs.')], Http::STATUS_BAD_REQUEST);
		}
		$displayName = trim($displayName);
		if (mb_strlen($displayName) > self::DISPLAY_NAME_MAX_LENGTH) {
			return new DataResponse(['message' => $this->l10n->t('The display name must not be longer than %d characters.', [self::DISPLAY_NAME_MAX_LENGTH])], Http::STATUS_BAD_REQUEST);
		}

		if ($apiPassword === null && $apiUrl !== $this->appConfig->getAppValueString(ConfigLexicon::API_URL)) {
			$apiPassword = '';
		}

		$this->appConfig->setAppValueString(ConfigLexicon::API_URL, $apiUrl);
		$this->appConfig->setAppValueString(ConfigLexicon::API_USER, $apiUser, lazy: true);
		if ($apiPassword !== null) {
			$this->appConfig->setAppValueString(ConfigLexicon::API_PASSWORD, $apiPassword, lazy: true, sensitive: true);
		}
		$this->appConfig->setAppValueString(ConfigLexicon::WEB_BRIDGE_URL, $webBridgeUrl);
		$this->appConfig->setAppValueBool(ConfigLexicon::VERIFY_TLS, $verifyTls, lazy: true);
		$this->appConfig->setAppValueBool(ConfigLexicon::ALLOW_LOCAL_ADDRESS, $allowLocalAddress, lazy: true);
		$this->appConfig->setAppValueBool(ConfigLexicon::ENABLED, $enabled);
		$this->appConfig->setAppValueString(ConfigLexicon::DISPLAY_NAME, $displayName);

		return new DataResponse([]);
	}

	/**
	 * Check the connection to the Call Bridge API with the given settings
	 *
	 * @param string $apiUrl Base URL of the Call Bridge API
	 * @param string $apiUser API user
	 * @param string|null $apiPassword Password of the API user, null to use the saved one if the URL is unchanged
	 * @param bool $verifyTls Verify the TLS certificate of the Call Bridge API
	 * @param bool $allowLocalAddress Allow the Call Bridge API on a local or private network address
	 */
	#[ApiRoute(verb: 'POST', url: '/settings/test')]
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function test(string $apiUrl, string $apiUser, #[\SensitiveParameter] ?string $apiPassword, bool $verifyTls, bool $allowLocalAddress = false): DataResponse {
		if ($apiUrl === '' || !$this->isValidUrl($apiUrl)) {
			return new DataResponse(['message' => $this->l10n->t('Please enter a valid http(s) URL.')], Http::STATUS_BAD_REQUEST);
		}

		$saved = $this->client->savedConnection();
		if ($apiPassword === null) {
			// The saved password must not be sent to any other host
			if ($apiUrl !== $saved['apiUrl']) {
				return new DataResponse(['message' => $this->l10n->t('Please enter the password again for a new API URL.')], Http::STATUS_BAD_REQUEST);
			}
			$apiPassword = $saved['password'];
		}

		try {
			$status = $this->client->get([
				'apiUrl' => $apiUrl,
				'user' => $apiUser,
				'password' => $apiPassword,
				'verifyTls' => $verifyTls,
				'allowLocalAddress' => $allowLocalAddress,
			], 'system/status');
		} catch (\Exception $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}

		return new DataResponse(['softwareVersion' => (string)$status->softwareVersion]);
	}

	/**
	 * Save the presets users pick from, checking their profiles on the saved connection
	 *
	 * @param list<array{id?: string, name?: string, description?: string, callProfile?: string, callLegProfile?: string}> $presets In the order users see them, the default first
	 * @return DataResponse<Http::STATUS_OK, array{presets: list<Preset>}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_BAD_GATEWAY, array{message: string}, array{}>
	 */
	#[ApiRoute(verb: 'PUT', url: '/settings/presets')]
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function savePresets(array $presets = []): DataResponse {
		$clean = [];
		foreach ($presets as $preset) {
			$name = trim((string)($preset['name'] ?? ''));
			$description = trim((string)($preset['description'] ?? ''));
			if ($name === '' || mb_strlen($name) > self::PRESET_NAME_MAX_LENGTH || mb_strlen($description) > self::PRESET_DESCRIPTION_MAX_LENGTH) {
				return new DataResponse(['message' => $this->l10n->t('Every preset needs a name of at most %1$d characters and a description of at most %2$d characters.', [self::PRESET_NAME_MAX_LENGTH, self::PRESET_DESCRIPTION_MAX_LENGTH])], Http::STATUS_BAD_REQUEST);
			}
			$id = (string)($preset['id'] ?? '');
			if (preg_match('/^[a-f0-9]{16}$/', $id) !== 1 || isset($clean[$id])) {
				$id = bin2hex(random_bytes(8));
			}
			$clean[$id] = [
				'id' => $id,
				'name' => $name,
				'description' => $description,
				'callProfile' => trim((string)($preset['callProfile'] ?? '')),
				'callLegProfile' => trim((string)($preset['callLegProfile'] ?? '')),
			];
		}

		$connection = $this->client->savedConnection();
		try {
			foreach (['callProfile', 'callLegProfile'] as $type) {
				foreach (array_unique(array_filter(array_column($clean, $type))) as $profileId) {
					if (!$this->profileExists($connection, $type, $profileId)) {
						return new DataResponse(['message' => $type === 'callProfile'
							? $this->l10n->t('Call profile %s does not exist on Cisco Meeting Server.', [$profileId])
							: $this->l10n->t('Call leg profile %s does not exist on Cisco Meeting Server.', [$profileId])], Http::STATUS_BAD_REQUEST);
					}
				}
			}
		} catch (\Exception $e) {
			return new DataResponse(['message' => $this->l10n->t('Could not check the profiles on Cisco Meeting Server: %s', [$e->getMessage()])], Http::STATUS_BAD_GATEWAY);
		}

		$this->presetStore->save(array_values($clean));
		return new DataResponse(['presets' => array_values($clean)]);
	}

	/**
	 * Call profiles and call leg profiles of the saved connection, to pick from for presets
	 *
	 * @return DataResponse<Http::STATUS_OK, array{callProfiles: list<array{id: string, name: string}>, callLegProfiles: list<array{id: string, name: string}>}, array{}>|DataResponse<Http::STATUS_BAD_GATEWAY, array{message: string}, array{}>
	 */
	#[ApiRoute(verb: 'GET', url: '/settings/profiles')]
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function profiles(): DataResponse {
		$connection = $this->client->savedConnection();
		try {
			return new DataResponse([
				'callProfiles' => $this->profileList($connection, 'callProfile'),
				'callLegProfiles' => $this->profileList($connection, 'callLegProfile'),
			]);
		} catch (\Exception $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}
	}

	/**
	 * @param Connection $connection
	 * @param 'callProfile'|'callLegProfile' $type
	 * @throws \Exception if the server cannot be asked
	 */
	private function profileExists(#[\SensitiveParameter] array $connection, string $type, string $profileId): bool {
		try {
			return $this->client->get($connection, $type . 's/' . rawurlencode($profileId))->getName() === $type;
		} catch (\Exception $e) {
			if (in_array($e->getCode(), [400, 404], true)) {
				return false;
			}
			throw $e;
		}
	}

	/**
	 * @param Connection $connection
	 * @param 'callProfile'|'callLegProfile' $type
	 * @return list<array{id: string, name: string}>
	 * @throws \Exception
	 */
	private function profileList(#[\SensitiveParameter] array $connection, string $type): array {
		// ponytail: first page only, follow offset/total if an installation has more than PROFILE_LIMIT profiles
		$xml = $this->client->get($connection, $type . 's?limit=' . self::PROFILE_LIMIT);
		$profiles = [];
		foreach ($xml->{$type} as $profile) {
			$profiles[] = ['id' => (string)$profile['id'], 'name' => (string)$profile->name];
		}
		return $profiles;
	}

	private function isValidUrl(string $url): bool {
		return $url === '' || (filter_var($url, FILTER_VALIDATE_URL) !== false && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true));
	}
}
