<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CiscoMeetingServer\Service;

use NCU\Calendar\Conference\ConferenceDetails;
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
	public function send(IUser $user, ConferenceDetails $details, string $hostUrl, string $guestUrl): bool {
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

	private function eventDetails(IL10N $l, IUser $user, string $title, ConferenceDetails $details, string $guestUrl): EMailDetails {
		$card = new EMailDetails($title);
		if ($details->start !== null) {
			$timeZone = $this->dateTimeZone->getTimeZone($details->start->getTimestamp(), $user->getUID());
			$start = $details->start->setTimezone($timeZone);
			$when = (string)$l->l('time', $start, ['width' => 'short']);
			if ($details->end !== null) {
				$when .= ' – ' . $l->l('time', $details->end->setTimezone($timeZone), ['width' => 'short']);
			}

			$card->setSubtitle((string)$l->l('date', $start, ['width' => 'full']))
				->setDateBadge((string)$l->l('date', $start, ['width' => '~MMM']), (string)$l->l('date', $start, ['width' => '~d']));
			$card->addRow($l->t('When'))->text($when);
		}
		$card->addRow($l->t('Guest link'))->link($guestUrl, $guestUrl);
		return $card;
	}
}
