<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Tests\Unit;

use NCU\Calendar\Conference\ConferenceDetails;
use NCU\Calendar\Conference\ConferenceFeature;
use NCU\Calendar\Conference\Exceptions\ConferenceException;
use OCA\CiscoMeetingServer\ConferenceProvider;
use OCA\CiscoMeetingServer\ConfigLexicon;
use OCA\CiscoMeetingServer\Service\CallBridgeClient;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ConferenceProviderTest extends TestCase {
	private IAppConfig&MockObject $appConfig;
	private IClient&MockObject $client;
	private ConferenceProvider $provider;
	private bool $enabled = true;
	private string $displayName = '';

	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->client = $this->createMock(IClient::class);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($this->client);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->provider = new ConferenceProvider($this->appConfig, new CallBridgeClient($this->appConfig, $clientService), $l10n, $this->createMock(IURLGenerator::class), $this->createMock(LoggerInterface::class));
	}

	private function configure(string $apiUrl, string $webBridgeUrl): void {
		$this->appConfig->method('getAppValueString')->willReturnMap([
			[ConfigLexicon::API_URL, '', false, $apiUrl],
			[ConfigLexicon::API_USER, '', true, 'apiuser'],
			[ConfigLexicon::API_PASSWORD, '', true, 'secret'],
			[ConfigLexicon::WEB_BRIDGE_URL, '', false, $webBridgeUrl],
			[ConfigLexicon::DISPLAY_NAME, '', false, $this->displayName],
		]);
		$this->appConfig->method('getAppValueBool')->willReturnMap([
			[ConfigLexicon::ENABLED, false, false, $this->enabled],
			[ConfigLexicon::VERIFY_TLS, true, true, true],
		]);
	}

	private function response(string $location = '', string $body = ''): IResponse&MockObject {
		$response = $this->createMock(IResponse::class);
		$response->method('getHeader')->with('Location')->willReturn($location);
		$response->method('getBody')->willReturn($body);
		return $response;
	}

	public function testNameDefaultsToProductName(): void {
		$this->configure('', '');

		$this->assertSame('Cisco Meeting Server', $this->provider->getName());
	}

	public function testNameUsesDisplayName(): void {
		$this->displayName = 'ACME Video';
		$this->configure('', '');

		$this->assertSame('ACME Video', $this->provider->getName());
	}

	public function testAvailableOnlyWhenConfigured(): void {
		$this->configure('https://cms.example.com:445', '');

		$this->assertFalse($this->provider->isAvailableForUser($this->createMock(IUser::class)));
	}

	public function testAvailableOnlyWhenEnabled(): void {
		$this->enabled = false;
		$this->configure('https://cms.example.com:445', 'https://join.example.com');

		$this->assertFalse($this->provider->isAvailableForUser($this->createMock(IUser::class)));
	}

	public function testAvailableWhenEnabledAndConfigured(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');

		$this->assertTrue($this->provider->isAvailableForUser($this->createMock(IUser::class)));
	}

	public function testCreatesCoSpaceAndReturnsJoinLink(): void {
		$this->configure('https://cms.example.com:445/', 'https://join.example.com/');
		$this->client->expects($this->once())
			->method('post')
			->with('https://cms.example.com:445/api/v1/coSpaces', $this->callback(fn (array $options): bool
				=> $options['auth'] === ['apiuser', 'secret']
				&& $options['form_params'] === ['name' => 'Weekly sync', 'requireCallId' => 'true']))
			->willReturn($this->response('/api/v1/coSpaces/a1b2-c3'));
		$this->client->expects($this->once())
			->method('get')
			->with('https://cms.example.com:445/api/v1/coSpaces/a1b2-c3')
			->willReturn($this->response(body: '<coSpace id="a1b2-c3"><name>Weekly sync</name><callId>123456</callId><secret>s3cr+t</secret></coSpace>'));

		$conference = $this->provider->createConference($this->createMock(IUser::class), new ConferenceDetails('Weekly sync'));

		$this->assertSame('a1b2-c3', $conference->id);
		$this->assertSame('https://join.example.com/meeting/123456?secret=s3cr%2Bt', $conference->links[0]->uri);
		$this->assertSame([ConferenceFeature::AUDIO, ConferenceFeature::VIDEO, ConferenceFeature::SCREEN], $conference->links[0]->features);
	}

	public function testThrowsWhenCoSpaceHasNoCallId(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');
		$this->client->method('post')->willReturn($this->response('/api/v1/coSpaces/a1b2-c3'));
		$this->client->method('get')->willReturn($this->response(body: '<coSpace id="a1b2-c3"><name>Weekly sync</name></coSpace>'));

		$this->expectException(ConferenceException::class);
		$this->provider->createConference($this->createMock(IUser::class), new ConferenceDetails('Weekly sync'));
	}

	public function testThrowsWhenRequestFails(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');
		$this->client->method('post')->willThrowException(new \RuntimeException('401 Unauthorized'));

		$this->expectException(ConferenceException::class);
		$this->provider->createConference($this->createMock(IUser::class), new ConferenceDetails('Weekly sync'));
	}
}
