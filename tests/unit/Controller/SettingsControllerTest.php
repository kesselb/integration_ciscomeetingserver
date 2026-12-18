<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Tests\Unit\Controller;

use OCA\CiscoMeetingServer\ConfigLexicon;
use OCA\CiscoMeetingServer\Controller\SettingsController;
use OCA\CiscoMeetingServer\Service\CallBridgeClient;
use OCP\AppFramework\Http;
use OCP\AppFramework\Services\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SettingsControllerTest extends TestCase {
	private const SAVED_URL = 'https://cms.example.com:445';

	private IAppConfig&MockObject $appConfig;
	private CallBridgeClient&MockObject $client;
	private SettingsController $controller;

	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getAppValueString')->with(ConfigLexicon::API_URL)->willReturn(self::SAVED_URL);
		$this->client = $this->createMock(CallBridgeClient::class);
		$this->client->method('savedConnection')->willReturn([
			'apiUrl' => self::SAVED_URL,
			'user' => 'apiuser',
			'password' => 'saved',
			'verifyTls' => true,
		]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->controller = new SettingsController($this->createMock(IRequest::class), $this->appConfig, $this->client, $l10n);
	}

	public function testSaveRejectsInvalidUrls(): void {
		$this->appConfig->expects($this->never())->method('setAppValueString');

		$response = $this->controller->save('ftp://cms.example.com', 'apiuser', null, 'https://join.example.com', true, true);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testSaveKeepsPasswordForSameUrl(): void {
		$keys = [];
		$this->appConfig->method('setAppValueString')->willReturnCallback(function (string $key) use (&$keys): bool {
			$keys[] = $key;
			return true;
		});

		$this->controller->save(self::SAVED_URL, 'apiuser', null, 'https://join.example.com', true, true);

		$this->assertNotContains(ConfigLexicon::API_PASSWORD, $keys);
	}

	public function testSaveClearsPasswordWhenUrlChanges(): void {
		$values = [];
		$this->appConfig->method('setAppValueString')->willReturnCallback(function (string $key, string $value) use (&$values): bool {
			$values[$key] = $value;
			return true;
		});

		$this->controller->save('https://other.example.com', 'apiuser', null, 'https://join.example.com', true, true);

		$this->assertSame('', $values[ConfigLexicon::API_PASSWORD]);
	}

	public function testSaveTrimsDisplayName(): void {
		$values = [];
		$this->appConfig->method('setAppValueString')->willReturnCallback(function (string $key, string $value) use (&$values): bool {
			$values[$key] = $value;
			return true;
		});

		$this->controller->save(self::SAVED_URL, 'apiuser', null, 'https://join.example.com', true, true, '  ACME Video ');

		$this->assertSame('ACME Video', $values[ConfigLexicon::DISPLAY_NAME]);
	}

	public function testSaveRejectsLongDisplayName(): void {
		$this->appConfig->expects($this->never())->method('setAppValueString');

		$response = $this->controller->save(self::SAVED_URL, 'apiuser', null, 'https://join.example.com', true, true, str_repeat('a', 65));

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testTestDoesNotSendSavedPasswordToAnotherHost(): void {
		$this->client->expects($this->never())->method('get');

		$response = $this->controller->test('https://attacker.example.com', 'apiuser', null, true);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testTestReturnsVersion(): void {
		$this->client->expects($this->once())
			->method('get')
			->with(['apiUrl' => self::SAVED_URL, 'user' => 'apiuser', 'password' => 'saved', 'verifyTls' => false], 'system/status')
			->willReturn(new \SimpleXMLElement('<status><softwareVersion>3.10</softwareVersion></status>'));

		$response = $this->controller->test(self::SAVED_URL, 'apiuser', null, false);

		$this->assertSame(['softwareVersion' => '3.10'], $response->getData());
	}

	public function testTestReturnsError(): void {
		$this->client->method('get')->willThrowException(new \RuntimeException('401 Unauthorized'));

		$response = $this->controller->test(self::SAVED_URL, 'apiuser', 'wrong', true);

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $response->getStatus());
		$this->assertSame(['message' => '401 Unauthorized'], $response->getData());
	}
}
