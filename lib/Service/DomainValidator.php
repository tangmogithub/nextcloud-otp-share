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
	public static function isAllowed(string $email, array $allowedDomains): bool {
		$normalised = self::normaliseEmail($email);
		if ($normalised === null || $allowedDomains === []) {
			return false;
		}
		$domain = substr($normalised, strrpos($normalised, '@') + 1);
		return in_array($domain, $allowedDomains, true);
	}
}
