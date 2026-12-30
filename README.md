# OTP Share for Nextcloud

Share files behind an email one-time code, restricted to email domains the
administrator allows.

Public links let anyone who has the link (and password) in. OTP Share adds a
second kind of link for files that should only reach people who can read mail
at an approved domain — for example your organisation's domain — without
giving recipients an account and without SSO.

## How it works

1. The administrator sets the Default allowed email domains (policy) under
   **Administration settings → Sharing → OTP Share**.
2. A user opens a file's sidebar in Files, goes to the **OTP Share** tab and
   creates a link. The link is shown once; copy it and send it to recipients
   through any channel.
3. A recipient opens the link and enters an email address at an allowed
   domain. The app sends a short-lived one-time code to that address using
   Nextcloud's own mailer (your server's SMTP settings).
4. After entering the code, the recipient can browse the shared folder and
   download files, or download the whole folder as ZIP (size-limited).
5. The owner can list and revoke links from the same sidebar tab. Code
   requests, verifications and downloads are written to an audit log table.

## Features

- Recipient builder in the sidebar: add chips with the input + Add button (Enter adds; example pattern buttons included). A domain (`@domain` or `domain`) means Everyone @domain — the WHOLE DOMAIN; an email means a SPECIFIC PERSON; mixing is allowed (max 50), with inline invalid/duplicate/covered errors and a summary line. Empty uses the Default allowed email domains (policy); when set, only those recipients can request a code (masked hint shown to recipients).
- Custom OTP email message: admin template `otp_email_message` plus an optional per-link message (max 1000 characters, per-link overrides admin), shown above the code in the OTP email and on the recipient page, with live preview. Placeholders `{file}` `{sender}` `{expiry}` (instance timezone, d/m/Y H:i with GMT offset label) `{recipients}` (masked). Privacy warning: `{file}` reveals the file name before verification. The copy box provides a ready-to-send message with the masked recipients, OTP method and expiry
- Default allowed email domains (policy), admin-configured (exact match; subdomains must be listed
  separately)
- Configurable code length, code expiry, attempt limit, resend cooldown,
  verified-session duration and default link expiry
- Create / list / revoke links from the Files sidebar
- Folder browsing, single-file download, ZIP download (max 500 files /
  200 MB)
- Audit log (`otp_share_audit` table, entries kept for one year); management/audit times follow the viewer's Nextcloud user timezone (d/m/Y H:i with GMT offset label), and the recipient watermark uses the instance default timezone
- Recipient watermark overlay (email, date, link id) on the document preview, configurable by the administrator. The watermark is for deterrence and traceability, not prevention: it does not stop screenshots, downloads or copying.
- Background cleanup of expired codes, links and old audit entries

## Security model

- Link tokens are 32 random bytes; only their SHA-256 hash is stored.
- Codes are stored as HMAC-SHA256 with a per-code salt, bound to the link and
  the recipient email; comparison is constant-time.
- Codes expire, are single-use, and lock after the configured number of
  failed attempts. Requests are rate-limited per email and per IP, with a
  resend cooldown, and Nextcloud brute-force throttling on the verify
  endpoint.
- Responses are generic: the app never reveals whether an address was
  accepted, and no file name or metadata is shown before verification.
- Files are resolved through the link owner's folder on every request, so
  access ends when the owner loses access or the file is deleted.
- Verified sessions are bound to one link and one email address and expire
  after the configured duration.

What this does **not** prove: that the person is a specific employee. It
proves they could read mail at that address at that moment. Anyone who can
read that mailbox, or who is forwarded the downloaded file, can get the
content. For identity-grade access, use internal shares with SSO/MFA instead.

## Audit history

Every link keeps an audit history, designed with ISO/IEC 27001:2022 controls A.8.15 (logging), A.8.16 (monitoring) and A.5.33 (protection of records) as a reference. Recorded events include link creation and revocation, code requests (including rejected requests), successful and failed verification (including lockouts), link and file views, file downloads and ZIP downloads.

The link owner can review this history in the Files sidebar and on the management page: a summary (views, people, downloads, ZIP downloads), a by-person table, a day-grouped timeline, an event filter and a CSV export. History is collapsed by default and management cards can be searched by file name.

Entries form a hash chain: each entry's hash covers the previous entry, so editing or deleting a stored entry breaks the chain and is reported by the integrity check shown next to the history. This provides tamper evidence, not tamper proofing against someone with full database control.

Audit entries are retained for a configurable period (default 365 days) and then removed by the cleanup job. IP address and user-agent are recorded for each event but are visible only to the link owner.

Each link is shown only once, at creation, with a Copy link button; it cannot be displayed or copied again later, including on the management page. If a link is lost, revoke it and create a new one. Per-link expiry can be chosen at creation (1, 7 or 30 days, a custom date, or the administrator default).

## Requirements

- Nextcloud 32–34, PHP 8.1+
- A working outgoing mail setup in Nextcloud (Administration settings →
  Basic settings → Email server), with deliverability to the allowed domains
  (check SPF/DKIM/DMARC for your sending domain)

## Install

From the Nextcloud App Store: **Apps → Security → OTP Share → Download and
enable**. Then set the allowed domains under Administration settings →
Sharing → OTP Share. Until at least one domain is configured, no codes are
sent.

Manual install (development): clone this repository into
`nextcloud/apps/otp_share`, run `npm ci && npm run build`, then enable the
app with `occ app:enable otp_share`.

## Development

```sh
npm ci
npm run build        # builds js/otp_share-init.js from src/main.js
phpunit              # unit tests for domain validation and OTP crypto
make release         # build the release tarball
```

## Limitations (v1)

- Read/download only: no upload, no online editing, no preview.
- ZIP download is capped at 500 files / 200 MB and is assembled in memory
  per file; larger folders must be downloaded file by file.
- The audit log is stored in the database; there is no admin UI for it yet.
- One verified session covers one link; recipients verify again per link
  after the session expires.

## License

AGPL-3.0-or-later. See [LICENSE](LICENSE).
