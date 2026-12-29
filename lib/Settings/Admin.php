<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Settings;

use OCA\CiscoMeetingServer\AppInfo\Application;
use OCA\CiscoMeetingServer\ConfigLexicon;
use OCA\CiscoMeetingServer\Service\PresetStore;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IAppConfig;
use OCP\AppFramework\Services\IInitialState;
use OCP\IL10N;
use OCP\Settings\IDelegatedSettings;
use OCP\Util;

class Admin implements IDelegatedSettings {
	public function __construct(
		private IAppConfig $appConfig,
		private IInitialState $initialState,
		private IL10N $l10n,
		private PresetStore $presetStore,
	) {
	}

	public function getForm(): TemplateResponse {
		$this->initialState->provideInitialState('admin-config', [
			'enabled' => $this->appConfig->getAppValueBool(ConfigLexicon::ENABLED),
			'apiUrl' => $this->appConfig->getAppValueString(ConfigLexicon::API_URL),
			'apiUser' => $this->appConfig->getAppValueString(ConfigLexicon::API_USER, lazy: true),
			'hasPassword' => $this->appConfig->getAppValueString(ConfigLexicon::API_PASSWORD, lazy: true) !== '',
			'webBridgeUrl' => $this->appConfig->getAppValueString(ConfigLexicon::WEB_BRIDGE_URL),
			'displayName' => $this->appConfig->getAppValueString(ConfigLexicon::DISPLAY_NAME),
			'verifyTls' => $this->appConfig->getAppValueBool(ConfigLexicon::VERIFY_TLS, true, lazy: true),
			'allowLocalAddress' => $this->appConfig->getAppValueBool(ConfigLexicon::ALLOW_LOCAL_ADDRESS, false, lazy: true),
			'presets' => array_values($this->presetStore->all()),
		]);

		Util::addScript(Application::APP_ID, Application::APP_ID . '-settings-admin');
		Util::addStyle(Application::APP_ID, Application::APP_ID . '-settings-admin');
		return new TemplateResponse(Application::APP_ID, 'settings-admin', renderAs: '');
	}

	public function getSection(): string {
		return 'online-meetings';
	}

	public function getPriority(): int {
		return 50;
	}

	public function getName(): ?string {
		return $this->l10n->t('Cisco Meeting Server');
	}

	public function getAuthorizedAppConfig(): array {
		return [];
	}
}
