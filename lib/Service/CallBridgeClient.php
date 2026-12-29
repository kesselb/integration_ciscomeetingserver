<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Service;

use OCA\CiscoMeetingServer\ConfigLexicon;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;

/**
 * Client for the Call Bridge API: form-encoded requests, XML responses
 *
 * @psalm-type Connection = array{apiUrl: string, user: string, password: string, verifyTls: bool, allowLocalAddress: bool}
 */
class CallBridgeClient {
	public function __construct(
		private IAppConfig $appConfig,
		private IClientService $clientService,
	) {
	}

	/**
	 * @return Connection
	 */
	public function savedConnection(): array {
		return [
			'apiUrl' => $this->appConfig->getAppValueString(ConfigLexicon::API_URL),
			'user' => $this->appConfig->getAppValueString(ConfigLexicon::API_USER, lazy: true),
			'password' => $this->appConfig->getAppValueString(ConfigLexicon::API_PASSWORD, lazy: true),
			'verifyTls' => $this->appConfig->getAppValueBool(ConfigLexicon::VERIFY_TLS, true, lazy: true),
			'allowLocalAddress' => $this->appConfig->getAppValueBool(ConfigLexicon::ALLOW_LOCAL_ADDRESS, false, lazy: true),
		];
	}

	/**
	 * @param Connection $connection
	 * @param array<string, string> $form
	 * @throws \Exception
	 */
	public function post(#[\SensitiveParameter] array $connection, string $path, array $form): IResponse {
		return $this->clientService->newClient()->post($this->url($connection, $path), $this->options($connection) + ['form_params' => $form]);
	}

	/**
	 * @param Connection $connection
	 * @throws \Exception
	 */
	public function get(#[\SensitiveParameter] array $connection, string $path): \SimpleXMLElement {
		$body = (string)$this->clientService->newClient()->get($this->url($connection, $path), $this->options($connection))->getBody();
		$xml = simplexml_load_string($body, options: LIBXML_NONET);
		if ($xml === false) {
			throw new \RuntimeException('Invalid XML from ' . $path);
		}
		return $xml;
	}

	/**
	 * @param Connection $connection
	 * @throws \Exception
	 */
	public function delete(#[\SensitiveParameter] array $connection, string $path): void {
		$this->clientService->newClient()->delete($this->url($connection, $path), $this->options($connection));
	}

	/**
	 * @param Connection $connection
	 */
	private function url(#[\SensitiveParameter] array $connection, string $path): string {
		return rtrim($connection['apiUrl'], '/') . '/api/v1/' . $path;
	}

	/**
	 * @param Connection $connection
	 */
	private function options(#[\SensitiveParameter] array $connection): array {
		return [
			'auth' => [$connection['user'], $connection['password']],
			'verify' => $connection['verifyTls'],
			'nextcloud' => ['allow_local_address' => $connection['allowLocalAddress']],
			'timeout' => 10,
		];
	}
}
