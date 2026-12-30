<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Service;

/**
 * Pure validation of recipient email addresses against an allow-list of
 * domains. No Nextcloud dependencies so it can be unit tested standalone.
 */
class DomainValidator {
	public const MAX_RECIPIENTS = 50;

	/**
	 * Parse an admin-entered list (comma, semicolon or whitespace separated)
	 * into normalised domain names.
	 *
	 * @return string[]
	 */
	public static function parseDomainList(string $raw): array {
		$parts = preg_split('/[\s,;]+/', strtolower(trim($raw))) ?: [];
		$domains = [];
		foreach ($parts as $part) {
			$domain = self::normaliseDomain($part);
			if ($domain !== null) {
				$domains[$domain] = true;
			}
		}
		return array_keys($domains);
	}

	public static function normaliseDomain(string $domain): ?string {
		$domain = strtolower(trim($domain));
		$domain = ltrim($domain, '@');
		$domain = rtrim($domain, '.');
		if ($domain === '' || strlen($domain) > 253) {
			return null;
		}
		if (!str_contains($domain, '.')) {
			return null;
		}
		if (preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $domain) !== 1) {
			return null;
		}
		return $domain;
	}

	/**
	 * Normalise an email address, or return null when it is not a plausible
	 * single mailbox address.
	 */
	public static function normaliseEmail(string $email): ?string {
		$email = strtolower(trim($email));
		if ($email === '' || strlen($email) > 254) {
			return null;
		}
		if (substr_count($email, '@') !== 1) {
			return null;
		}
		[$local, $domain] = explode('@', $email, 2);
		if ($local === '' || strlen($local) > 64) {
			return null;
		}
		if (preg_match('/^[a-z0-9.!#$%&\'*+\/=?^_`{|}~-]+$/', $local) !== 1) {
			return null;
		}
		if (str_starts_with($local, '.') || str_ends_with($local, '.') || str_contains($local, '..')) {
			return null;
		}
		if (self::normaliseDomain($domain) === null) {
			return null;
		}
		return $local . '@' . $domain;
	}

	/**
	 * Exact domain match only: subdomains of an allowed domain are NOT
	 * allowed unless listed separately.
	 *
	 * @param string[] $allowedDomains normalised domains
	 */
	/**
	 * Parse a per-link recipient restriction: comma-separated email
	 * addresses and/or domains, e.g. "partner.com, a@x.com".
	 * Empty means no per-link restriction.
	 *
	 * @return string[] normalised entries
	 * @throws \InvalidArgumentException on too many or invalid entries
	 */
	public static function parseRecipients(?string $raw): array {
		if ($raw === null || trim($raw) === '') {
			return [];
		}
		$parts = explode(',', $raw);
		if (count($parts) > self::MAX_RECIPIENTS) {
			throw new \InvalidArgumentException('A link can be restricted to at most ' . self::MAX_RECIPIENTS . ' recipients.');
		}
		$recipients = [];
		foreach ($parts as $part) {
			$entry = strtolower(trim($part));
			if (str_starts_with($entry, '*@')) {
				$entry = substr($entry, 2);
			} elseif (str_starts_with($entry, '@')) {
				$entry = substr($entry, 1);
			}
			if ($entry === '') {
				throw new \InvalidArgumentException('Invalid recipient: empty entry. Use an email address or a domain such as partner.com.');
			}
			if (str_contains($entry, '@')) {
				$domain = self::normaliseDomain(substr(strrchr($entry, '@'), 1));
				if (substr_count($entry, '@') !== 1 || filter_var($entry, FILTER_VALIDATE_EMAIL) === false || $domain === null) {
					throw new \InvalidArgumentException('Invalid recipient "' . $entry . '". Use an email address or a domain such as partner.com.');
				}
				$entry = substr($entry, 0, strpos($entry, '@')) . '@' . $domain;
			} else {
				$domain = self::normaliseDomain($entry);
				if ($domain === null) {
					throw new \InvalidArgumentException('Invalid recipient "' . $entry . '". Use an email address or a domain such as partner.com.');
				}
				$entry = $domain;
			}
			$recipients[$entry] = true;
		}
		return array_keys($recipients);
	}

	/** Normalised storage form, or null when unrestricted. */
	public static function normalizeRecipients(?string $raw): ?string {
		$list = self::parseRecipients($raw);
		return $list === [] ? null : implode(', ', $list);
	}

	/**
	 * A set per-link restriction replaces the admin allowed domains:
	 * only the listed addresses / domains may request a code.
	 */
	public static function isRecipientAllowed(string $email, ?string $recipients, array $allowedDomains): bool {
		try {
			$list = self::parseRecipients($recipients);
		} catch (\InvalidArgumentException) {
			return false;
		}
		if ($list === []) {
			return self::isAllowed($email, $allowedDomains);
		}
		$email = strtolower(trim($email));
		$domain = str_contains($email, '@') ? self::normaliseDomain(substr(strrchr($email, '@'), 1)) : null;
		return in_array($email, $list, true) || ($domain !== null && in_array($domain, $list, true));
	}

	/** Masked hint such as "*@partner.com, s***t@partner.com and 2 more". */
	public static function maskedRecipientsHint(?string $recipients, int $max = 3): string {
		try {
			$list = self::parseRecipients($recipients);
		} catch (\InvalidArgumentException) {
			return '';
		}
		if ($list === []) {
			return '';
		}
		$masked = array_map(static fn (string $entry): string => self::maskRecipient($entry), $list);
		$hint = implode(', ', array_slice($masked, 0, max(1, $max)));
		if (count($masked) > $max) {
			$hint .= ' and ' . (count($masked) - $max) . ' more';
		}
		return $hint;
	}

	private static function maskRecipient(string $entry): string {
		if (!str_contains($entry, '@')) {
			return '*@' . $entry;
		}
		[$local, $domain] = explode('@', $entry, 2);
		$maskedLocal = strlen($local) <= 2 ? $local[0] . '***' : $local[0] . '***' . $local[strlen($local) - 1];
		return $maskedLocal . '@' . $domain;
	}

	/** Exact admin-domain match only. @param string[] $allowedDomains */
	public static function isAllowed(string $email, array $allowedDomains): bool {
		$normalised = self::normaliseEmail($email);
		if ($normalised === null || $allowedDomains === []) {
			return false;
		}
		$domain = substr($normalised, strrpos($normalised, '@') + 1);
		return in_array($domain, $allowedDomains, true);
	}
}
