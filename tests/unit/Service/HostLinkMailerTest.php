<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Tests\Unit\Service;

use NCU\Calendar\OnlineMeeting\MeetingDetails;
use OCA\CiscoMeetingServer\Service\HostLinkMailer;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use OCP\Mail\EMailDetails;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class HostLinkMailerTest extends TestCase {
	private IMailer&MockObject $mailer;
	private IEMailTemplate&MockObject $template;
	private IMessage&MockObject $message;
	private HostLinkMailer $hostLinkMailer;

	protected function setUp(): void {
		$this->template = $this->createMock(IEMailTemplate::class);
		$this->message = $this->createMock(IMessage::class);
		$this->mailer = $this->createMock(IMailer::class);
		$this->mailer->method('createEMailTemplate')->willReturn($this->template);
		$this->mailer->method('createMessage')->willReturn($this->message);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('l')->willReturnCallback(fn (string $type, \DateTimeInterface $time, array $options): string => $time->format(match ($options['width']) {
			'full' => 'l, F j, Y',
			'short' => 'g:i A',
			'~MMM' => 'M',
			'~d' => 'j',
		}));
		$l10nFactory = $this->createMock(IFactory::class);
		$l10nFactory->method('getUserLanguage')->willReturn('de');
		$l10nFactory->method('get')->willReturn($l10n);
		$dateTimeZone = $this->createMock(IDateTimeZone::class);
		$dateTimeZone->method('getTimeZone')->willReturn(new \DateTimeZone('Europe/Berlin'));

		$this->hostLinkMailer = new HostLinkMailer($this->mailer, $l10nFactory, $dateTimeZone);
	}

	private function user(?string $email): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getEMailAddress')->willReturn($email);
		$user->method('getDisplayName')->willReturn('Alice');
		$user->method('getUID')->willReturn('alice');
		return $user;
	}

	public function testSkipsUserWithoutEmail(): void {
		$this->mailer->expects($this->never())->method('send');

		$this->assertFalse($this->hostLinkMailer->send($this->user(null), new MeetingDetails('Planning'), 'https://host', 'https://guest'));
	}

	public function testSendsHostLinkInUserLanguage(): void {
		$this->template->expects($this->once())->method('setLanguage')->with('de');
		$this->template->expects($this->once())->method('setSubject')->with('Host link for Planning');
		$this->template->expects($this->once())->method('addBodyButton')->with('Join as host', 'https://host');
		$this->message->expects($this->once())->method('setTo')->with(['alice@example.com' => 'Alice']);
		$this->mailer->expects($this->once())->method('send')->with($this->message);

		$details = new MeetingDetails('Planning', new \DateTimeImmutable('2027-01-14 09:00 UTC'), new \DateTimeImmutable('2027-01-14 10:30 UTC'));
		$this->assertTrue($this->hostLinkMailer->send($this->user('alice@example.com'), $details, 'https://host', 'https://guest'));
	}

	public static function dataWhen(): array {
		return [
			'one day' => ['2027-01-14 09:00 UTC', '2027-01-14 10:30 UTC', 'Thursday, January 14, 2027, 10:00 AM – 11:30 AM (Europe/Berlin)'],
			'across midnight in the user time zone' => ['2027-01-14 21:00 UTC', '2027-01-15 00:00 UTC', 'Thursday, January 14, 2027, 10:00 PM – Friday, January 15, 2027, 1:00 AM (Europe/Berlin)'],
			'no end' => ['2027-01-14 09:00 UTC', null, 'Thursday, January 14, 2027, 10:00 AM (Europe/Berlin)'],
		];
	}

	public static function dataWhenAllDay(): array {
		return [
			'one day' => ['2027-01-14', '2027-01-15', 'Thursday, January 14, 2027 (all day)'],
			'two days' => ['2027-01-14', '2027-01-16', 'Thursday, January 14, 2027 – Friday, January 15, 2027 (all day)'],
			'no end' => ['2027-01-14', null, 'Thursday, January 14, 2027 (all day)'],
		];
	}

	#[DataProvider('dataWhenAllDay')]
	public function testWhenAllDayShowsDatesWithoutConverting(string $start, ?string $end, string $expected): void {
		$card = null;
		$this->template->method('addBodyDetails')->willReturnCallback(function (EMailDetails $details) use (&$card): void {
			$card = $details;
		});
		$zone = new \DateTimeZone('Pacific/Auckland');

		$this->hostLinkMailer->send($this->user('alice@example.com'), new MeetingDetails('Offsite', new \DateTimeImmutable($start, $zone), $end === null ? null : new \DateTimeImmutable($end, $zone), allDay: true), 'https://host', 'https://guest');

		$this->assertInstanceOf(EMailDetails::class, $card);
		$this->assertSame($expected, $card->getRows()[0]->getParts()[0]['text']);
	}

	#[DataProvider('dataWhen')]
	public function testWhenIsAbsoluteWithTimeZone(string $start, ?string $end, string $expected): void {
		$card = null;
		$this->template->method('addBodyDetails')->willReturnCallback(function (EMailDetails $details) use (&$card): void {
			$card = $details;
		});

		$this->hostLinkMailer->send($this->user('alice@example.com'), new MeetingDetails('Planning', new \DateTimeImmutable($start), $end === null ? null : new \DateTimeImmutable($end)), 'https://host', 'https://guest');

		$this->assertInstanceOf(EMailDetails::class, $card);
		$this->assertSame('When', $card->getRows()[0]->getLabel());
		$this->assertSame($expected, $card->getRows()[0]->getParts()[0]['text']);
	}
}
