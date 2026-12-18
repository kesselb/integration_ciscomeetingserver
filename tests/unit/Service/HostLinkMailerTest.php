<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Tests\Unit\Service;

use NCU\Calendar\Conference\ConferenceDetails;
use OCA\CiscoMeetingServer\Service\HostLinkMailer;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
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
		$l10n->method('l')->willReturn('formatted');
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

		$this->assertFalse($this->hostLinkMailer->send($this->user(null), new ConferenceDetails('Planning'), 'https://host', 'https://guest'));
	}

	public function testSendsHostLinkInUserLanguage(): void {
		$this->template->expects($this->once())->method('setLanguage')->with('de');
		$this->template->expects($this->once())->method('setSubject')->with('Host link for Planning');
		$this->template->expects($this->once())->method('addBodyButton')->with('Join as host', 'https://host');
		$this->message->expects($this->once())->method('setTo')->with(['alice@example.com' => 'Alice']);
		$this->mailer->expects($this->once())->method('send')->with($this->message);

		$details = new ConferenceDetails('Planning', new \DateTimeImmutable('2027-01-14 09:00 UTC'), new \DateTimeImmutable('2027-01-14 10:30 UTC'));
		$this->assertTrue($this->hostLinkMailer->send($this->user('alice@example.com'), $details, 'https://host', 'https://guest'));
	}
}
