<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCP\IConfig;
use OCP\IUserSession;

/**
 * Display times (1.7.1). Management/audit times follow the viewer's
 * Nextcloud user timezone (user config core/timezone), falling back to the
 * instance default timezone. Recipient-facing times (watermark, {expiry})
 * use the instance default timezone. Nothing is hardcoded to a zone.
 */
final class TimezoneService {
    public function __construct(
        private IConfig $config,
        private IUserSession $userSession,
    ) {
    }

    public function userTimezone(): DateTimeZone {
        $user = $this->userSession->getUser();
        if ($user !== null) {
            $zone = $this->validZone($this->config->getUserValue($user->getUID(), 'core', 'timezone', ''));
            if ($zone !== null) {
                return $zone;
            }
        }
        return $this->instanceTimezone();
    }

    public function instanceTimezone(): DateTimeZone {
        return $this->validZone((string)$this->config->getSystemValue('default_timezone', ''))
            ?? $this->validZone(date_default_timezone_get())
            ?? new DateTimeZone('UTC');
    }

    public function userTimezoneName(): string {
        return $this->userTimezone()->getName();
    }

    /** d/m/Y H:i plus a GMT offset label derived from the zone, e.g. GMT+7. */
    public function format(int $timestamp, DateTimeZone $zone): string {
        $date = (new DateTimeImmutable('@' . $timestamp))->setTimezone($zone);
        $offset = $date->getOffset();
        $sign = $offset < 0 ? '-' : '+';
        $hours = intdiv(abs($offset), 3600);
        $minutes = intdiv(abs($offset) % 3600, 60);
        $label = 'GMT' . $sign . $hours . ($minutes > 0 ? sprintf(':%02d', $minutes) : '');
        return $date->format('d/m/Y H:i') . ' ' . $label;
    }

    public function formatForUser(int $timestamp): string {
        return $this->format($timestamp, $this->userTimezone());
    }

    public function formatForInstance(int $timestamp): string {
        return $this->format($timestamp, $this->instanceTimezone());
    }

    private function validZone(string $name): ?DateTimeZone {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        try {
            return new DateTimeZone($name);
        } catch (\Exception) {
            return null;
        }
    }
}
