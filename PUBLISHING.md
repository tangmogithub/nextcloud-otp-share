# Publishing OTP Share to the Nextcloud App Store

Steps marked **[Mo]** need Mo's own accounts. Nothing here has been done yet.

## 0. Before anything

- [ ] Replace every `REPLACE_ME` in `appinfo/info.xml` and this file with the
      real GitHub owner/repository.
- [ ] Set a real author name/email in `appinfo/info.xml`.
- [ ] Take screenshots (Files sidebar tab, public verification page, admin
      settings) on a test instance, put them in `screenshots/`, and uncomment
      the `<screenshot>` lines in `appinfo/info.xml`.
- [ ] Test on a real Nextcloud 33 instance: install, set allowed domains,
      create a link, receive a code at a real mailbox, download a file and a
      folder ZIP, revoke the link. **This has not been done yet** — only unit
      tests and PHP syntax checks have run so far.

## 1. GitHub repository **[Mo]**

- [ ] Create a public repository, e.g. `nextcloud-otp-share`, under Mo's
      GitHub account. The App Store requires the source to be public and
      licensed AGPL-3.0-or-later (already the case).
- [ ] Push this directory. Do not commit `node_modules/` (see `.gitignore`).
- [ ] Tag the release: `git tag v1.0.0 && git push --tags`.

## 2. App Store account **[Mo]**

- [ ] Register at https://apps.nextcloud.com/ with Mo's email.
- [ ] The app id is `otp_share`. It was not present in the App Store app list
      when checked (1,135 apps), but registration is first-come-first-served,
      so register promptly.

## 3. Code-signing certificate **[Mo]**

Apps on the App Store must be code-signed with a certificate issued by
Nextcloud for the app id.

- [ ] In the App Store web UI, open **Submit app for review**. Enter app id
      `otp_share` and the repository URL, and use **Generate key and CSR**
      (creates the private key in the browser; it is downloaded as
      `otp_share.key` and never uploaded).
- [ ] Store `otp_share.key` somewhere safe and backed up (password manager).
      It signs every release; losing it means requesting a new certificate
      and waiting for review again.
- [ ] Submitting opens a pull request against
      `nextcloud/app-certificate-requests` on your behalf. Wait for a
      Nextcloud maintainer to review and merge it; the signed certificate
      (`otp_share.crt`) is posted back on that pull request.
      Review time is outside our control.
- [ ] Note: the pull request commit shows your name and account email
      publicly on GitHub.

## 4. Register the app **[Mo]**

- [ ] In the App Store, **Developer → Register app**, using the issued
      certificate and the proof-of-ownership signature produced with the
      private key (the form explains the exact `openssl` command).

## 5. Build, sign and upload the release

- [ ] Build the tarball: `make release` (produces
      `build/otp_share-1.0.0.tar.gz` containing a top-level `otp_share/`
      folder, without dev files).
- [ ] Sign the app contents and the archive. The standard flow uses
      `occ integrity:sign-app` from a Nextcloud server checkout plus an
      OpenSSL SHA-512 signature of the tarball; the GitHub workflow in
      `.github/workflows/release.yml` automates this once these repository
      secrets are set **[Mo]**:
      - `APP_PRIVATE_KEY` — contents of `otp_share.key`
      - `APP_CERTIFICATE` — contents of `otp_share.crt`
      - `APP_STORE_TOKEN` — API token from the App Store account
- [ ] Upload the release (download URL + signature) in the App Store UI or
      via the workflow. The archive must be downloadable at a public URL,
      e.g. a GitHub release asset.

## 6. After publishing

- [ ] On sobm.ntcloudbox.com, install via **Apps → OTP Share → Download and
      enable** (web UI, no server access needed).
- [ ] Set allowed domains to `ntplc.co.th` under Administration settings →
      Sharing → OTP Share.
- [ ] Send a test code to a real `@ntplc.co.th` mailbox and confirm it
      arrives (not in spam) before announcing the feature.
- [ ] For every future release: bump `version` in `appinfo/info.xml`, update
      `CHANGELOG.md`, tag, and repeat step 5. Test against each new Nextcloud
      major version before declaring support in `info.xml`.
