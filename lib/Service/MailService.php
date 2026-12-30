<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Service;

use OCP\IL10N;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;

class MailService {
	public function __construct(
		private IMailer $mailer,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Send a one-time code using Nextcloud's configured mailer (the server's
	 * SMTP settings). The file name is deliberately not included.
	 */
	public function sendCode(string $email, string $code, int $expiryMinutes, ?string $recipientsHint = null, ?string $customMessage = null): bool {
		try {
			$template = $this->mailer->createEMailTemplate('otp_share.code');
			$template->setSubject($this->l10n->t('Your one-time code: %s', [$code]));
			$template->addHeader();
			$template->addHeading($this->l10n->t('One-time code'));
			if ($customMessage !== null && $customMessage !== '') { $template->addBodyText($customMessage); }
			$template->addBodyText($this->l10n->t('Use this code to open the shared file:'));
			$template->addBodyText($code);
			$template->addBodyText($this->l10n->t('The code expires in %s minute(s). If you did not request it, you can ignore this email.', [$expiryMinutes]));
			if ($recipientsHint !== null && $recipientsHint !== '') {
				$template->addBodyText($this->l10n->t('This link is restricted to these recipients: %s. Only they can request a code for it.', [$recipientsHint]));
			}
			$template->addFooter();

			$message = $this->mailer->createMessage();
			$message->setTo([$email]);
			$message->useTemplate($template);
			$failed = $this->mailer->send($message);
			return $failed === [];
		} catch (\Throwable $e) {
			$this->logger->error('OTP Share: failed to send code email', ['exception' => $e]);
			return false;
		}
	}
}
