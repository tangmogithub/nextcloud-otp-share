# Changelog

All notable changes to OTP Share are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/).

## [1.7.1] - 2026-12-30

### Fixed

- Management and audit times (created, expires, history, last seen) follow the viewer's Nextcloud user timezone setting (core/timezone), falling back to the instance default timezone, shown as d/m/Y H:i with a GMT offset label derived from the zone.
- Recipient watermark and `{expiry}` use the instance default timezone with a derived GMT offset label; Asia/Bangkok / GMT+7 are no longer hardcoded.
- OTP email expiry text now shows the real configured expiry minutes instead of always 1 minute.

## [1.7.0] - 2026-12-30

### Added

- Recipient builder in the sidebar replaces the free-text field: input + Add button (Enter adds), removable chips, example pattern buttons, summary line and inline invalid/duplicate/covered errors. A domain (`@domain` or `domain`) means Everyone @domain — the WHOLE DOMAIN; an email means a SPECIFIC PERSON; mixing is allowed. Empty uses the Default allowed email domains (policy) (global setting renamed to say so).
- Custom OTP email message: admin template `otp_email_message` plus an optional per-link message (max 1000 characters, per-link overrides admin), shown above the code in the OTP email and on the recipient page, with live preview in the sidebar. Placeholders `{file}` `{sender}` `{expiry}` (GMT+7) `{recipients}` (masked); privacy warning when `{file}` is used, as it reveals the file name before verification.
- Database migration adds a nullable `message` column; existing links are unchanged (admin template applies). 1.6 recipient logic and the GMT+7 watermark are unchanged.

## [1.6.0] - 2026-12-30

### Added

- Per-link recipient restriction: optionally restrict a new link to comma-separated email addresses or domains (e.g. `partner.com, a@x.com`, max 50, validated). Empty keeps the admin allowed domains; when set, only those recipients can request a code and they replace the admin domains for that link.
- Masked recipient hint on the recipient page, in the ready-to-send copy message and in the OTP email (e.g. `*@partner.com`, `s***t@partner.com`, max 3 plus \"and N more\").
- Copy-link box now provides a ready-to-send message stating the masked allowed recipients, the email OTP method and the link expiry. Management cards show the restriction or the admin allowed domains.
- Audit `code_request_rejected` with reason `recipient_not_allowed` for restricted links.
- Database migration adds a nullable `recipients` column; existing links are unchanged.

## [1.5.1] - 2026-12-30

### Fixed

- Watermark date shown as d/m/Y H:i GMT+7 (Bangkok).
- Folder listing file sizes are human-readable (B/KB/MB/GB) and long file names wrap within the card.

## [1.5.0] - 2026-12-30

### Added

- Recipient watermark overlay (email, date, link id) on document preview, with admin toggle and text template.

## [1.4.3] - 2026-12-30

### Fixed

- Browser OTP verification failed because the verify form did not carry the email.

## [1.4.2] - 2026-12-30

### Fixed

- Syntax error in ShareService broke 1.4.1; release workflow now lints all PHP files.

## [1.4.1] - 2026-12-30

### Fixed

- Recipient code request/verification crashed (500) in 1.4.0; fixed method signatures across ShareService, ConfigService, controllers and public template.

## [1.4.0] - 2026-12-30

### Added

- Per-link expiry choice at creation (1/7/30 days or custom date) and a big Copy link button with copied feedback
- ISO-aligned audit history (ISO/IEC 27001:2022 A.8.15/A.8.16/A.5.33 as design reference): summary, by-person and by-day views, event filter, CSV export, hash-chain integrity, configurable retention (default 365 days)
- Compact management cards with search; history collapsed by default

## [1.3.0] - 2026-12-30

### Changed

- Verified file page is now a full-screen viewer like the native
  public share: slim header with file name and Download, preview
  fills the remaining viewport on desktop and mobile
- Management page is an opaque card with larger text, readable
  audit table, high-contrast status pills and a clear Revoke button

## [1.2.0] - 2026-12-30

### Added

- Admin-customizable public page heading, introduction and help text
  with default templates and a {domains} placeholder
- "Use a different email" action on the code step
- Audit history in the Files sidebar OTP Share tab

### Fixed

- PDF preview blocked by Nextcloud's frame-ancestors 'none' CSP on
  streamed responses; preview now allows same-origin framing
- Public page redesigned as an opaque card with larger text and
  centered buttons, readable on any theme background

## [1.1.2] - 2026-12-29

### Fixed

- Management page no longer fails with "CSRF check failed" when opened
  from the app navigation (NoCSRFRequired on the page controller)

## [1.1.1] - 2026-12-29

### Fixed

- PDF preview no longer blocked by Chrome: the sandboxed iframe and
  sandbox CSP header are now applied to text previews only

## [1.1.0] - 2026-12-29

### Added

- Inline preview after verification for images, PDF, video, audio and
  text files, with download still available; other file types show a
  clear download-to-open state
- Management page (app navigation) listing your OTP links with status,
  expiry, download count, per-link audit history and revoke
- Owner-only audit endpoint: GET /api/links/{id}/audit

### Changed

- Public verification page redesigned with a clear three-step indicator,
  full-width inputs and a prominent primary action
- Folder entries now open the file page (preview + download) instead of
  downloading immediately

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
