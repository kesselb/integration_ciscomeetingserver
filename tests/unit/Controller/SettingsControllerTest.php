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
use OCA\CiscoMeetingServer\Service\PresetStore;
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
	private PresetStore&MockObject $presetStore;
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
			'allowLocalAddress' => false,
		]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->presetStore = $this->createMock(PresetStore::class);

		$this->controller = new SettingsController($this->createMock(IRequest::class), $this->appConfig, $this->client, $l10n, $this->presetStore);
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
			->with(['apiUrl' => self::SAVED_URL, 'user' => 'apiuser', 'password' => 'saved', 'verifyTls' => false, 'allowLocalAddress' => true], 'system/status')
			->willReturn(new \SimpleXMLElement('<status><softwareVersion>3.10</softwareVersion></status>'));

		$response = $this->controller->test(self::SAVED_URL, 'apiuser', null, false, true);

		$this->assertSame(['softwareVersion' => '3.10'], $response->getData());
	}

	public function testTestReturnsError(): void {
		$this->client->method('get')->willThrowException(new \RuntimeException('401 Unauthorized'));

		$response = $this->controller->test(self::SAVED_URL, 'apiuser', 'wrong', true);

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $response->getStatus());
		$this->assertSame(['message' => '401 Unauthorized'], $response->getData());
	}

	public function testSavePresetsNeedsAName(): void {
		$this->presetStore->expects($this->never())->method('save');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->savePresets([['name' => ' ']])->getStatus());
	}

	public function testSavePresetsRefusesUnknownProfiles(): void {
		$this->client->method('get')->willReturnCallback(fn (array $connection, string $path): \SimpleXMLElement => match ($path) {
			'callProfiles/cp-1' => new \SimpleXMLElement('<callProfile id="cp-1" />'),
			default => throw new \RuntimeException('404 Not Found', 404),
		});
		$this->presetStore->expects($this->never())->method('save');

		$response = $this->controller->savePresets([['name' => 'Webinar', 'callProfile' => 'cp-1', 'callLegProfile' => 'clp-gone']]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Call leg profile %s does not exist on Cisco Meeting Server.'], $response->getData());
	}

	public function testSavePresetsKeepsValidIdsAndGeneratesOthers(): void {
		$this->client->expects($this->once())->method('get')->with($this->anything(), 'callProfiles/cp-1')->willReturn(new \SimpleXMLElement('<callProfile id="cp-1" />'));
		$saved = null;
		$this->presetStore->expects($this->once())->method('save')->willReturnCallback(function (array $presets) use (&$saved): void {
			$saved = $presets;
		});

		$response = $this->controller->savePresets([
			['id' => '0123456789abcdef', 'name' => ' Meeting '],
			['id' => 'bogus', 'name' => 'Webinar', 'description' => 'Only hosts present', 'callProfile' => 'cp-1'],
		]);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['presets' => $saved], $response->getData());
		$this->assertSame(['id' => '0123456789abcdef', 'name' => 'Meeting', 'description' => '', 'callProfile' => '', 'callLegProfile' => ''], $saved[0]);
		$this->assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $saved[1]['id']);
		$this->assertSame(['Webinar', 'Only hosts present', 'cp-1'], [$saved[1]['name'], $saved[1]['description'], $saved[1]['callProfile']]);
	}

	public function testSavePresetsReportsUnreachableServer(): void {
		$this->client->method('get')->willThrowException(new \RuntimeException('Connection refused'));
		$this->presetStore->expects($this->never())->method('save');

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $this->controller->savePresets([['name' => 'Webinar', 'callProfile' => 'cp-1']])->getStatus());
	}

	public function testProfilesListsIdsAndNames(): void {
		$this->client->method('get')->willReturnCallback(fn (array $connection, string $path): \SimpleXMLElement => match ($path) {
			'callProfiles?limit=100' => new \SimpleXMLElement('<callProfiles total="1"><callProfile id="cp-1"><name>Webinar</name></callProfile></callProfiles>'),
			'callLegProfiles?limit=100' => new \SimpleXMLElement('<callLegProfiles total="1"><callLegProfile id="clp-1" /></callLegProfiles>'),
		});

		$this->assertSame([
			'callProfiles' => [['id' => 'cp-1', 'name' => 'Webinar']],
			'callLegProfiles' => [['id' => 'clp-1', 'name' => '']],
		], $this->controller->profiles()->getData());
	}
}
