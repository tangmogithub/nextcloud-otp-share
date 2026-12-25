# Changelog

All notable changes to OTP Share are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/).

## [1.0.0] - Unreleased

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
