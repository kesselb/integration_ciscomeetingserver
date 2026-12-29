<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Service;

use NCU\Calendar\OnlineMeeting\MeetingDetails;
use OCA\CiscoMeetingServer\AppInfo\Application;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use OCP\Mail\EMailDetails;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;

class HostLinkMailer {
	public function __construct(
		private IMailer $mailer,
		private IFactory $l10nFactory,
		private IDateTimeZone $dateTimeZone,
	) {
	}

	/**
	 * Email the host link of a meeting to the user
	 *
	 * @return bool false if the user has no email address
	 * @throws \Exception if sending fails
	 */
	public function send(IUser $user, MeetingDetails $details, #[\SensitiveParameter] string $hostUrl, #[\SensitiveParameter] string $guestUrl): bool {
		$email = $user->getEMailAddress();
		if ($email === null || $email === '') {
			return false;
		}

		$language = $this->l10nFactory->getUserLanguage($user);
		$l = $this->l10nFactory->get(Application::APP_ID, $language);
		$title = $details->title !== '' ? $details->title : $l->t('Untitled event');
		$subject = $l->t('Host link for %s', [$title]);

		$template = $this->mailer->createEMailTemplate(Application::APP_ID . '.hostLink', ['title' => $title]);
		$template->setLanguage($language);
		$template->setSubject($subject);
		$template->addHeader();
		$template->addHeading($subject);
		$template->addBodyText($l->t('Join with this link to host the meeting. Your guests use the link in the event.'));
		$template->addBodyDetails($this->eventDetails($l, $user, $title, $details, $guestUrl));
		$template->addBodyButton($l->t('Join as host'), $hostUrl);
		$template->addBodyNote(
			$l->t('Anyone with this link joins as host. Do not forward this email.'),
			$l->t('Keep this link private.'),
			IEMailTemplate::NOTE_WARNING,
		);
		$template->addFooter();

		$message = $this->mailer->createMessage();
		$message->setTo([$email => $user->getDisplayName()]);
		$message->useTemplate($template);
		$this->mailer->send($message);
		return true;
	}

	private function eventDetails(IL10N $l, IUser $user, string $title, MeetingDetails $details, #[\SensitiveParameter] string $guestUrl): EMailDetails {
		$card = new EMailDetails($title);
		if ($details->start !== null && $details->allDay) {
			$start = $details->start;
			$card->setDateBadge((string)$l->l('date', $start, ['width' => '~MMM']), (string)$l->l('date', $start, ['width' => '~d']));
			$card->addRow($l->t('When'))->text($this->whenAllDay($l, $start, $details->end?->modify('-1 day')));
		} elseif ($details->start !== null) {
			$timeZone = $this->dateTimeZone->getTimeZone($details->start->getTimestamp(), $user->getUID());
			$start = $details->start->setTimezone($timeZone);
			$card->setDateBadge((string)$l->l('date', $start, ['width' => '~MMM']), (string)$l->l('date', $start, ['width' => '~d']));
			$card->addRow($l->t('When'))->text($this->when($l, $start, $details->end?->setTimezone($timeZone), $timeZone->getName()));
		}
		$card->addRow($l->t('Guest link'))->link($guestUrl, $guestUrl);
		return $card;
	}

	private function whenAllDay(IL10N $l, \DateTimeImmutable $first, ?\DateTimeImmutable $last): string {
		$date = fn (\DateTimeImmutable $day): string => (string)$l->l('date', $day, ['width' => 'full']);

		if ($last === null || $last->format('Y-m-d') <= $first->format('Y-m-d')) {
			// TRANSLATORS All-day meeting on one day, e.g. "Thursday, January 14, 2027 (all day)"
			return $l->t('%s (all day)', [$date($first)]);
		}
		// TRANSLATORS All-day meeting over several days, e.g. "Thursday, January 14, 2027 – Friday, January 15, 2027 (all day)"
		return $l->t('%1$s – %2$s (all day)', [$date($first), $date($last)]);
	}

	private function when(IL10N $l, \DateTimeImmutable $start, ?\DateTimeImmutable $end, string $timeZone): string {
		$date = fn (\DateTimeImmutable $time): string => (string)$l->l('date', $time, ['width' => 'full']);
		$time = fn (\DateTimeImmutable $time): string => (string)$l->l('time', $time, ['width' => 'short']);

		if ($end === null) {
			// TRANSLATORS Start of a meeting, e.g. "Thursday, January 14, 2027, 10:00 AM (Europe/Berlin)"
			return $l->t('%1$s, %2$s (%3$s)', [$date($start), $time($start), $timeZone]);
		}
		if ($start->format('Y-m-d') === $end->format('Y-m-d')) {
			// TRANSLATORS Meeting on one day, e.g. "Thursday, January 14, 2027, 10:00 AM – 11:30 AM (Europe/Berlin)"
			return $l->t('%1$s, %2$s – %3$s (%4$s)', [$date($start), $time($start), $time($end), $timeZone]);
		}
		// TRANSLATORS Meeting across days, e.g. "Thursday, January 14, 2027, 10:00 PM – Friday, January 15, 2027, 1:00 AM (Europe/Berlin)"
		return $l->t('%1$s, %2$s – %3$s, %4$s (%5$s)', [$date($start), $time($start), $date($end), $time($end), $timeZone]);
	}
}
