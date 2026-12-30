<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Controller;

use OCA\OtpShare\AppInfo\Application;
use OCA\OtpShare\Db\OtpShareLink; use OCA\OtpShare\Db\OtpShareLinkMapper;
use OCA\OtpShare\Service\ConfigService;
use OCA\OtpShare\Service\DomainValidator;
use OCA\OtpShare\Service\ShareService; use OCA\OtpShare\Service\TimezoneService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UseSession;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IRequest;
use OCP\ISession;
use OCP\IURLGenerator;

class PublicController extends Controller {
	public function __construct(
		IRequest $request,
		private ShareService $shareService, private OtpShareLinkMapper $linkMapper,
		private ConfigService $config, private TimezoneService $timezone,
		private ISession $session,
		private IURLGenerator $urlGenerator,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[UseSession]
	#[NoCSRFRequired]
	public function show(string $token, string $path = ''): TemplateResponse {
		$link = $this->validLink($token);
		if ($link === null) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
		}

		$email = $this->verifiedEmail($link);
		if ($email === null) {
			// No file name or metadata is exposed before verification, except a file name the sender/admin explicitly put in the custom message via {file}.
			return $this->render('request', [
				'token' => $token,
				'recipientsHint' => DomainValidator::maskedRecipientsHint($link->getRecipients()),
				'customMessage' => $this->shareService->renderMessage($link),
				'domains' => DomainValidator::maskedRecipientsHint($link->getRecipients()) === '' ? $this->config->getAllowedDomains() : [],
				'message' => $this->session->get('otp_share_message'),
			]);
		}
		$this->session->remove('otp_share_message');

		$node = $this->shareService->resolveSharedNode($link);
		if ($node === null) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
		}
		if ($node instanceof Folder && $path !== '') {
			$child = $this->shareService->resolveChild($node, $path);
			if ($child === null) {
				return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
			}
			$node = $child;
		}

		$entries = [];
		if ($node instanceof Folder) {
			foreach ($node->getDirectoryListing() as $child) {
				$childPath = trim($path . '/' . $child->getName(), '/');
				$entries[] = [
					'name' => $child->getName(),
					'isFolder' => $child instanceof Folder,
					'size' => $child->getSize(),
					'path' => $childPath,
					'url' => $this->urlGenerator->linkToRoute('otp_share.public.show', ['token' => $token, 'path' => $childPath]),
				];
			}
			usort($entries, static fn (array $a, array $b): int => [$b['isFolder'], $a['name']] <=> [$a['isFolder'], $b['name']]);
		}

		$this->shareService->audit($link, $email, 'view', $this->request->getRemoteAddress(), $this->request->getHeader('User-Agent'), $link->getIsFolder() ? ($path !== '' ? $link->getFileName() . '/' . $path . '/' : $link->getFileName() . '/') : $link->getFileName(), 'success', $link->getIsFolder() ? 'folder' : 'file');

		return $this->render('browse', [
			'token' => $token,
			'email' => $email,
			'name' => $node->getName(),
			'isFolder' => $node instanceof Folder,
			'path' => $path,
			'parentPath' => $path === '' ? null : trim(dirname($path), '.'),
			'entries' => $entries,
			'parentUrl' => $path === '' ? null : $this->urlGenerator->linkToRoute('otp_share.public.show', ['token' => $token, 'path' => trim(dirname($path), '.')]),
			'downloadUrl' => $this->urlGenerator->linkToRoute('otp_share.public.download', ['token' => $token, 'path' => $path]),
			'previewUrl' => $this->urlGenerator->linkToRoute('otp_share.public.preview', ['token' => $token, 'path' => $path]),
			'previewKind' => $node instanceof File ? self::previewKind($node->getMimeType()) : null,
			'mimeType' => $node instanceof File ? $node->getMimeType() : null,
			'watermarkText' => $node instanceof File && $this->config->watermarkEnabled() ? strtr($this->config->watermarkText(), ['{email}' => $email, '{date}' => $this->timezone->formatForInstance(time()), '{link}' => (string)$link->getId()]) : null,
			'zipUrl' => $this->urlGenerator->linkToRoute('otp_share.public.downloadZip', ['token' => $token, 'path' => $path]),
		]);
	}

	#[PublicPage]
	#[UseSession]
	#[BruteForceProtection(action: 'otp_share_request')]
	public function requestCode(string $token, string $email = ''): RedirectResponse {
		$link = $this->validLink($token);
		if ($link !== null) {
			$this->shareService->requestCode($link, $email, $this->request->getRemoteAddress(), $this->request->getHeader('User-Agent'));
			// Remember the address so the verify form can be prefilled.
			$this->session->set('otp_share_pending_email', strtolower(trim($email)));
		}
		// Generic message either way: never reveal whether the address was
		// accepted or whether the link exists.
		$this->session->set('otp_share_message', 'sent');
		return new RedirectResponse($this->urlGenerator->linkToRoute('otp_share.public.show', ['token' => $token]));
	}

	#[PublicPage]
	#[UseSession]
	#[BruteForceProtection(action: 'otp_share_verify')]
	public function verifyCode(string $token, string $email = '', string $code = ''): TemplateResponse|RedirectResponse {
		$link = $this->validLink($token);
		if ($link === null) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
		}
		if ($email === '') {
			$email = (string)($this->session->get('otp_share_pending_email') ?? '');
		}
		$verified = $this->shareService->verifyCode($link, $email, $code, $this->request->getRemoteAddress(), $this->request->getHeader('User-Agent'));
		if ($verified === null) {
			$response = $this->render('request', [
				'token' => $token,
				'recipientsHint' => DomainValidator::maskedRecipientsHint($link->getRecipients()),
				'customMessage' => $this->shareService->renderMessage($link),
				'domains' => DomainValidator::maskedRecipientsHint($link->getRecipients()) === '' ? $this->config->getAllowedDomains() : [],
				'message' => 'failed',
				'email' => $email,
			], Http::STATUS_UNAUTHORIZED);
			$response->throttle(['action' => 'otp_share_verify']);
			return $response;
		}

		$this->session->set($this->sessionKey($link), [
			'email' => $verified,
			'expires' => time() + $this->config->getSessionDurationMinutes() * 60,
		]);
		return new RedirectResponse($this->urlGenerator->linkToRoute('otp_share.public.show', ['token' => $token]));
	}

	#[PublicPage]
	#[UseSession]
	public function changeEmail(string $token): RedirectResponse {
		$this->session->remove('otp_share_pending_email');
		$this->session->remove('otp_share_message');
		return new RedirectResponse($this->urlGenerator->linkToRoute('otp_share.public.show', ['token' => $token]));
	}

	#[PublicPage]
	#[UseSession]
	#[NoCSRFRequired]
	public function download(string $token, string $path = ''): StreamResponse|TemplateResponse {
		$resolved = $this->resolveVerified($token, $path);
		if ($resolved === null) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
		}
		[$link, $email, $node] = $resolved;
		if (!($node instanceof File)) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
		}
		$stream = $node->fopen('rb');
		if ($stream === false) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
		}
		$this->shareService->recordDownload($link, $email, $this->request->getRemoteAddress(), $this->request->getHeader('User-Agent'), $path !== '' ? $link->getFileName() . '/' . $path : $link->getFileName());
		$response = new StreamResponse($stream);
		$response->addHeader('Content-Disposition', 'attachment; filename="' . rawurlencode($node->getName()) . '"');
		$response->addHeader('Content-Type', $node->getMimeType());
		$response->addHeader('Content-Length', (string)$node->getSize());
		return $response;
	}

	#[PublicPage]
	#[UseSession]
	#[NoCSRFRequired]
	public function preview(string $token, string $path = ''): StreamResponse|TemplateResponse {
		$resolved = $this->resolveVerified($token, $path);
		if ($resolved === null) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
		}
		[$link, $email, $node] = $resolved;
		if (!($node instanceof File) || self::previewKind($node->getMimeType()) === null) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
		}
		$stream = $node->fopen('rb');
		if ($stream === false) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
		}
		$response = new StreamResponse($stream);
		$response->addHeader('Content-Disposition', 'inline; filename="' . rawurlencode($node->getName()) . '"');
		$response->addHeader('Content-Type', $node->getMimeType());
		$response->addHeader('Content-Length', (string)$node->getSize());
		$response->addHeader('X-Content-Type-Options', 'nosniff');
		// Nextcloud's default CSP for streamed responses is
		// frame-ancestors 'none', which makes Chrome refuse to render
		// the preview (PDF viewer included) inside our own iframe.
		$this->shareService->audit($link, $email, 'view', $this->request->getRemoteAddress(), $this->request->getHeader('User-Agent'), $path !== '' ? $link->getFileName() . '/' . $path : $link->getFileName(), 'success', 'preview'); $response->setContentSecurityPolicy(new ContentSecurityPolicy()); $response->setContentSecurityPolicy(new ContentSecurityPolicy());
		if (self::previewKind($node->getMimeType()) === 'text') {
			$response->addHeader('Content-Security-Policy', "default-src 'none'; sandbox");
		}
		return $response;
	}

	private static function previewKind(string $mimeType): ?string {
		$mimeType = strtolower(trim(explode(';', $mimeType)[0]));
		return match (true) {
			str_starts_with($mimeType, 'image/') => 'image',
			$mimeType === 'application/pdf' => 'pdf',
			str_starts_with($mimeType, 'video/') => 'video',
			str_starts_with($mimeType, 'audio/') => 'audio',
			$mimeType === 'text/plain', $mimeType === 'text/markdown' => 'text',
			default => null,
		};
	}

	#[PublicPage]
	#[UseSession]
	#[NoCSRFRequired]
	public function downloadZip(string $token, string $path = ''): StreamResponse|TemplateResponse {
		$resolved = $this->resolveVerified($token, $path);
		if ($resolved === null) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
		}
		[$link, $email, $node] = $resolved;
		if (!($node instanceof Folder) || !class_exists(\ZipArchive::class)) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_NOT_FOUND);
		}

		$tmpFile = tempnam(sys_get_temp_dir(), 'otp_share_zip_');
		if ($tmpFile === false) {
			return $this->render('invalid', ['token' => $token], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
		$zip = new \ZipArchive();
		if ($zip->open($tmpFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
			@unlink($tmpFile);
			return $this->render('invalid', ['token' => $token], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$fileCount = 0;
		$totalBytes = 0;
		$tooLarge = false;
		$walk = function (Folder $folder, string $prefix) use (&$walk, $zip, &$fileCount, &$totalBytes, &$tooLarge): void {
			foreach ($folder->getDirectoryListing() as $child) {
				if ($tooLarge) {
					return;
				}
				if ($child instanceof Folder) {
					$walk($child, $prefix . $child->getName() . '/');
				} elseif ($child instanceof File) {
					$fileCount++;
					$totalBytes += $child->getSize();
					if ($fileCount > ShareService::ZIP_MAX_FILES || $totalBytes > ShareService::ZIP_MAX_BYTES) {
						$tooLarge = true;
						return;
					}
					$stream = $child->fopen('rb');
					if ($stream === false) {
						continue;
					}
					$content = stream_get_contents($stream);
					fclose($stream);
					if ($content !== false) {
						$zip->addFromString($prefix . $child->getName(), $content);
					}
				}
			}
		};
		$walk($node, '');
		$zip->close();

		if ($tooLarge) {
			@unlink($tmpFile);
			return $this->render('tooLarge', ['token' => $token], Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}

		$this->shareService->audit($link, $email, 'download_zip', $this->request->getRemoteAddress(), $this->request->getHeader('User-Agent'), $path !== '' ? $link->getFileName() . '/' . $path . '/' : $link->getFileName() . '/', 'success', 'zip'); $link->setDownloadCount($link->getDownloadCount() + 1); $this->linkMapper->update($link);
		$stream = fopen($tmpFile, 'rb');
		register_shutdown_function(static function () use ($tmpFile): void {
			@unlink($tmpFile);
		});
		$response = new StreamResponse($stream);
		$response->addHeader('Content-Disposition', 'attachment; filename="' . rawurlencode($node->getName()) . '.zip"');
		$response->addHeader('Content-Type', 'application/zip');
		$response->addHeader('Content-Length', (string)filesize($tmpFile));
		return $response;
	}

	/**
	 * @return array{0: OtpShareLink, 1: string, 2: \OCP\Files\Node}|null
	 */
	private function auditDenied(OtpShareLink $link, string $email, string $reason, ?string $filePath = null): void { $this->shareService->audit($link, $email, 'access_denied', $this->request->getRemoteAddress(), $this->request->getHeader('User-Agent'), $filePath ?? $link->getFileName(), 'denied', $reason); } private function validLink(string $token): ?OtpShareLink { try { $link = $this->shareService->getLinkByToken($token); } catch (\OCP\AppFramework\Db\DoesNotExistException) { return null; } if ($link === null) { return null; } if (!$this->shareService->isUsable($link)) { $this->auditDenied($link, '', $link->getRevoked() ? 'revoked' : 'expired'); return null; } return $link; } private function resolveVerified(string $token, string $path): ?array {
		$link = $this->validLink($token);
		if ($link === null) {
			return null;
		}
		$email = $this->verifiedEmail($link);
		if ($email === null) { $this->auditDenied($link, '', 'not_verified', $path !== '' ? $link->getFileName() . '/' . $path : $link->getFileName()); return null;
		}
		$node = $this->shareService->resolveSharedNode($link);
		if ($node === null) {
			return null;
		}
		if ($path !== '') {
			if (!($node instanceof Folder)) {
				return null;
			}
			$node = $this->shareService->resolveChild($node, $path);
			if ($node === null) {
				return null;
			}
		}
		return [$link, $email, $node];
	}

	private function verifiedEmail(OtpShareLink $link): ?string {
		$data = $this->session->get($this->sessionKey($link));
		if (!is_array($data) || !isset($data['email'], $data['expires'])) {
			return null;
		}
		if ((int)$data['expires'] < time()) {
			$this->session->remove($this->sessionKey($link));
			return null;
		}
		return (string)$data['email'];
	}

	private function sessionKey(OtpShareLink $link): string {
		return 'otp_share_verified_' . $link->getId();
	}

	private function render(string $state, array $params, int $status = Http::STATUS_OK): TemplateResponse {
		$params['state'] = $state;
		$token = (string)($params['token'] ?? '');
		$params['requestUrl'] = $this->urlGenerator->linkToRoute('otp_share.public.requestCode', ['token' => $token]);
		$params['verifyUrl'] = $this->urlGenerator->linkToRoute('otp_share.public.verifyCode', ['token' => $token]);
		$params['changeEmailUrl'] = $this->urlGenerator->linkToRoute('otp_share.public.changeEmail', ['token' => $token]);
		$params['publicHeading'] = $this->config->getPublicHeading();
		$params['publicIntro'] = $this->config->getPublicIntro();
		$params['publicHelp'] = $this->config->getPublicHelp();
		$params['pendingEmail'] = $this->session->get('otp_share_pending_email') ?? '';
		$response = new TemplateResponse(Application::APP_ID, 'public', $params, 'guest');
		$response->setStatus($status);
		return $response;
	}
}
