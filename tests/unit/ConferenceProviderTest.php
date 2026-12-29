<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Tests\Unit;

use NCU\Calendar\OnlineMeeting\Exceptions\OnlineMeetingException;
use NCU\Calendar\OnlineMeeting\MeetingDetails;
use NCU\Calendar\OnlineMeeting\MeetingFeature;
use NCU\Calendar\OnlineMeeting\MeetingPreset;
use OCA\CiscoMeetingServer\ConferenceProvider;
use OCA\CiscoMeetingServer\ConfigLexicon;
use OCA\CiscoMeetingServer\Db\Room;
use OCA\CiscoMeetingServer\Db\RoomMapper;
use OCA\CiscoMeetingServer\Service\CallBridgeClient;
use OCA\CiscoMeetingServer\Service\CoSpaceService;
use OCA\CiscoMeetingServer\Service\PresetStore;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Services\IAppConfig;
use OCP\AppFramework\Utility\ITimeFactory;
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
	private RoomMapper&MockObject $roomMapper;
	private IUser&MockObject $user;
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

		$this->roomMapper = $this->createMock(RoomMapper::class);
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(1767225600);
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');

		$this->provider = new ConferenceProvider($this->appConfig, new CallBridgeClient($this->appConfig, $clientService), $l10n, $this->createMock(IURLGenerator::class), $this->createMock(LoggerInterface::class), new CoSpaceService($this->roomMapper, $timeFactory), new PresetStore($this->appConfig));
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
			[ConfigLexicon::ALLOW_LOCAL_ADDRESS, false, true, false],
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
				&& $options['nextcloud']['allow_local_address'] === false
				&& $options['form_params'] === ['name' => 'Weekly sync', 'requireCallId' => 'true']))
			->willReturn($this->response('/api/v1/coSpaces/a1b2-c3'));
		$this->client->expects($this->once())
			->method('get')
			->with('https://cms.example.com:445/api/v1/coSpaces/a1b2-c3')
			->willReturn($this->response(body: '<coSpace id="a1b2-c3"><name>Weekly sync</name><callId>123456</callId><secret>s3cr+t</secret></coSpace>'));

		$conference = $this->provider->createMeeting($this->createMock(IUser::class), new MeetingDetails('Weekly sync'));

		$this->assertSame('a1b2-c3', $conference->id);
		$this->assertSame('https://join.example.com/meeting/123456?secret=s3cr%2Bt', $conference->links[0]->uri);
		$this->assertSame([MeetingFeature::AUDIO, MeetingFeature::VIDEO, MeetingFeature::SCREEN], $conference->links[0]->features);
	}

	public function testPresetsComeFromConfig(): void {
		$this->appConfig->method('getAppValueArray')->with(ConfigLexicon::PRESETS)->willReturn([
			['id' => 'meeting', 'name' => 'Meeting'],
			['id' => 'webinar', 'name' => 'Webinar', 'description' => 'Only hosts present', 'callLegProfile' => 'p1'],
			['id' => 'broken'],
			'not a preset',
		]);

		$this->assertEquals([
			new MeetingPreset('meeting', 'Meeting'),
			new MeetingPreset('webinar', 'Webinar', 'Only hosts present'),
		], $this->provider->getPresets($this->user));
	}

	public function testCreateAppliesPresetProfiles(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');
		$this->appConfig->method('getAppValueArray')->willReturn([
			['id' => 'webinar', 'name' => 'Webinar', 'callLegProfile' => 'p1'],
		]);
		$this->client->expects($this->once())
			->method('post')
			->with($this->anything(), $this->callback(fn (array $options): bool
				=> $options['form_params'] === ['name' => 'Town hall', 'requireCallId' => 'true', 'callLegProfile' => 'p1']))
			->willReturn($this->response('/api/v1/coSpaces/a1b2-c3'));
		$this->client->method('get')->willReturn($this->response(body: '<coSpace id="a1b2-c3"><callId>123456</callId><secret>s3cret</secret></coSpace>'));

		$this->provider->createMeeting($this->user, new MeetingDetails('Town hall', preset: 'webinar'));
	}

	public function testCreateRefusesUnknownPreset(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');
		$this->appConfig->method('getAppValueArray')->willReturn([]);
		$this->client->expects($this->never())->method('post');

		$this->expectException(OnlineMeetingException::class);
		$this->provider->createMeeting($this->user, new MeetingDetails('Town hall', preset: 'webinar'));
	}

	public function testThrowsWhenCoSpaceHasNoCallId(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');
		$this->client->method('post')->willReturn($this->response('/api/v1/coSpaces/a1b2-c3'));
		$this->client->method('get')->willReturn($this->response(body: '<coSpace id="a1b2-c3"><name>Weekly sync</name></coSpace>'));

		$this->expectException(OnlineMeetingException::class);
		$this->provider->createMeeting($this->createMock(IUser::class), new MeetingDetails('Weekly sync'));
	}

	public function testThrowsWhenRequestFails(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');
		$this->client->method('post')->willThrowException(new \RuntimeException('401 Unauthorized'));

		$this->expectException(OnlineMeetingException::class);
		$this->provider->createMeeting($this->createMock(IUser::class), new MeetingDetails('Weekly sync'));
	}

	public function testCreateRemembersCoSpaceForOrganizer(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');
		$this->client->method('post')->willReturn($this->response('/api/v1/coSpaces/a1b2-c3'));
		$this->client->method('get')->willReturn($this->response(body: '<coSpace id="a1b2-c3"><callId>123456</callId><secret>s3cret</secret></coSpace>'));
		$this->roomMapper->expects($this->once())
			->method('insert')
			->with($this->callback(fn (Room $room): bool
				=> $room->getUserId() === 'alice'
				&& $room->getCospaceId() === 'a1b2-c3'
				&& $room->getName() === 'Weekly sync'
				&& $room->getCreatedAt() === 1767225600
				&& $room->getLastUsedAt() === 1767225600));

		$this->provider->createMeeting($this->user, new MeetingDetails('Weekly sync'));
	}

	public function testCreateReturnsConferenceWhenRememberingFails(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');
		$this->client->method('post')->willReturn($this->response('/api/v1/coSpaces/a1b2-c3'));
		$this->client->method('get')->willReturn($this->response(body: '<coSpace id="a1b2-c3"><callId>123456</callId><secret>s3cret</secret></coSpace>'));
		$this->roomMapper->method('insert')->willThrowException(new \RuntimeException('Database down'));

		$conference = $this->provider->createMeeting($this->user, new MeetingDetails('Weekly sync'));

		$this->assertSame('a1b2-c3', $conference->id);
	}

	public function testRoomsAreTheUsersRememberedCoSpaces(): void {
		$room = new Room();
		$room->setCospaceId('a1b2-c3');
		$room->setName('Weekly sync');
		$this->roomMapper->expects($this->once())
			->method('findByUser')
			->with('alice', 50)
			->willReturn([$room]);

		$rooms = $this->provider->getMeetings($this->user);

		$this->assertCount(1, $rooms);
		$this->assertSame('a1b2-c3', $rooms[0]->id);
		$this->assertSame('Weekly sync', $rooms[0]->name);
	}

	public function testConferenceOfRoomHasJoinLinkAndMarksRoomUsed(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');
		$room = new Room();
		$room->setCospaceId('a1b2-c3');
		$room->setLastUsedAt(1);
		$this->roomMapper->method('findForUser')->with('alice', 'a1b2-c3')->willReturn($room);
		$this->client->expects($this->once())
			->method('get')
			->with('https://cms.example.com:445/api/v1/coSpaces/a1b2-c3')
			->willReturn($this->response(body: '<coSpace id="a1b2-c3"><callId>123456</callId><secret>s3cret</secret></coSpace>'));
		$this->roomMapper->expects($this->once())->method('update')->with($room);

		$conference = $this->provider->getMeeting($this->user, 'a1b2-c3');

		$this->assertSame('https://join.example.com/meeting/123456?secret=s3cret', $conference->links[0]->uri);
		$this->assertSame(1767225600, $room->getLastUsedAt());
	}

	public function testConferenceOfAnotherUsersRoomIsRefused(): void {
		$this->roomMapper->method('findForUser')->willThrowException(new DoesNotExistException(''));
		$this->client->expects($this->never())->method('get');

		$this->expectException(OnlineMeetingException::class);
		$this->provider->getMeeting($this->user, 'a1b2-c3');
	}

	public function testRoomIsForgottenWhenCoSpaceIsGone(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');
		$room = new Room();
		$this->roomMapper->method('findForUser')->willReturn($room);
		$this->client->method('get')->willThrowException(new \RuntimeException('Not Found', 404));
		$this->roomMapper->expects($this->once())->method('delete')->with($room);

		$this->expectException(OnlineMeetingException::class);
		$this->provider->getMeeting($this->user, 'a1b2-c3');
	}

	public function testRoomIsKeptWhenServerFails(): void {
		$this->configure('https://cms.example.com:445', 'https://join.example.com');
		$this->roomMapper->method('findForUser')->willReturn(new Room());
		$this->client->method('get')->willThrowException(new \RuntimeException('Internal Server Error', 500));
		$this->roomMapper->expects($this->never())->method('delete');

		$this->expectException(OnlineMeetingException::class);
		$this->provider->getMeeting($this->user, 'a1b2-c3');
	}
}
