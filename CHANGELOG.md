# Changelog

All notable changes to OTP Share are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/).

## [1.0.2] - 2026-12-29

### Fixed

- Public link page no longer fails with "CSRF check failed" when opened
  while logged in (NoCSRFRequired on show/download endpoints)

## [1.0.1] - 2026-12-29

### Changed

- Public verification page is now two clear steps: enter email, then enter
  the code sent to that address (no duplicate email field)

## [1.0.0] - 2026-12-29

### Added

- OTP-gated share links restricted to administrator-configured email domains
- Files sidebar tab to create, list and revoke links
- Public verification page: email entry, one-time code by email, verified
  session bound to link and email
- Folder browsing, file download and size-limited ZIP download
- Admin settings: allowed domains, code length/expiry/attempts, resend
  cooldown, session duration, default link expiry
- Audit log table and hourly cleanup background job
- Rate limiting, brute-force throttling, hashed tokens and codes
