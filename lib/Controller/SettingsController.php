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
use OCA\CiscoMeetingServer\Settings\Admin;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\AppFramework\Services\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;

class SettingsController extends OCSController {
	private const DISPLAY_NAME_MAX_LENGTH = 64;

	public function __construct(
		IRequest $request,
		private IAppConfig $appConfig,
		private CallBridgeClient $client,
		private IL10N $l10n,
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
	 */
	#[ApiRoute(verb: 'PUT', url: '/settings')]
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function save(string $apiUrl, string $apiUser, ?string $apiPassword, string $webBridgeUrl, bool $verifyTls, bool $enabled, string $displayName = ''): DataResponse {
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
	 */
	#[ApiRoute(verb: 'POST', url: '/settings/test')]
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function test(string $apiUrl, string $apiUser, ?string $apiPassword, bool $verifyTls): DataResponse {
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
			], 'system/status');
		} catch (\Exception $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}

		return new DataResponse(['softwareVersion' => (string)$status->softwareVersion]);
	}

	private function isValidUrl(string $url): bool {
		return $url === '' || (filter_var($url, FILTER_VALIDATE_URL) !== false && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true));
	}
}
