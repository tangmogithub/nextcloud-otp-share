<?php
/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
style('otp_share', 'style');
$state = $_['state'] ?? 'invalid';
$pending = $_['email'] ?? $_['pendingEmail'] ?? '';
$step = 3;
if ($state === 'request') {
	$step = $pending === '' ? 1 : 2;
}
$isViewer = $state === 'browse' && empty($_['isFolder']); $humanSize = static function ($bytes) { $units = ['B', 'KB', 'MB', 'GB']; $i = 0; $v = (float)($bytes ?? 0); while ($v >= 1024 && $i < count($units) - 1) { $v /= 1024; $i++; } return $i === 0 ? ((int)$v) . ' B' : number_format($v, 1) . ' ' . $units[$i]; };
?>
<?php if ($isViewer): ?>
<div class="otp-share-viewer">
	<header class="otp-share-viewer-head">
		<div class="otp-share-viewer-title">
			<strong><?php p($_['name']); ?></strong>
			<span class="otp-share-viewer-verified"><?php p($l->t('Verified as %s', [$_['email']])); ?></span>
		</div>
		<div class="otp-share-viewer-actions">
			<?php if (!empty($_['parentPath'])): ?>
				<a class="button" href="<?php p($_['parentUrl']); ?>"><?php p($l->t('Back')); ?></a>
			<?php endif; ?>
			<a class="button primary" href="<?php p($_['downloadUrl']); ?>"><?php p($l->t('Download')); ?></a>
		</div>
	</header>
	<?php $previewKind = $_['previewKind'] ?? null; ?>
	<?php if (in_array($previewKind, ['image', 'video', 'audio'], true)): ?>
		<div class="otp-share-viewer-body otp-share-viewer-media">
			<?php if ($previewKind === 'image'): ?>
				<img class="otp-share-preview-image" src="<?php p($_['previewUrl']); ?>" alt="<?php p($_['name']); ?>">
			<?php elseif ($previewKind === 'video'): ?>
				<video class="otp-share-preview-video" controls src="<?php p($_['previewUrl']); ?>"></video>
			<?php else: ?>
				<audio class="otp-share-preview-audio" controls src="<?php p($_['previewUrl']); ?>"></audio>
			<?php endif; ?>
		</div>
	<?php elseif ($previewKind === 'pdf' || $previewKind === 'text'): ?>
		<iframe class="otp-share-viewer-frame" src="<?php p($_['previewUrl'] . ($previewKind === 'pdf' ? '#zoom=page-width' : '')); ?>"<?php if ($previewKind === 'text'): ?> sandbox=""<?php endif; ?> title="<?php p($l->t('Preview')); ?>"></iframe>
	<?php else: ?>
		<div class="otp-share-viewer-body">
			<p class="otp-share-preview-none"><?php p($l->t('No preview is available for this file. Use Download to open it.')); ?></p>
		</div>
	<?php endif; ?>
	<?php if (!empty($_['watermarkText'])): ?>
		<div class="otp-share-watermark" aria-hidden="true"><?php for ($i = 0; $i < 48; $i++): ?><span><?php p($_['watermarkText']); ?></span><?php endfor; ?></div>
	<?php endif; ?>
</div>
<?php else: ?>
<div class="otp-share-box<?php p($state === 'browse' ? ' otp-share-box-wide' : ''); ?>">
	<h2><?php p($l->t('OTP Share')); ?></h2>
	<?php if ($state === 'request'): ?>
		<ol class="otp-share-steps" aria-label="<?php p($l->t('Verification steps')); ?>">
			<li class="<?php p($step === 1 ? 'is-current' : 'is-done'); ?>"><?php p($l->t('1. Enter email')); ?></li>
			<li class="<?php p($step === 2 ? 'is-current' : ($step > 2 ? 'is-done' : '')); ?>"><?php p($l->t('2. Receive code')); ?></li>
			<li class="<?php p($step === 3 ? 'is-current' : ''); ?>"><?php p($l->t('3. Open file')); ?></li>
		</ol>
	<?php endif; ?>
	<?php if ($state === 'invalid'): ?>
		<p class="otp-share-error"><?php p($l->t('This link is invalid, expired or has been revoked.')); ?></p>
		<p class="otp-share-hint"><?php p($l->t('Ask the person who shared it for a new link.')); ?></p>
	<?php elseif ($state === 'tooLarge'): ?>
		<p class="otp-share-error"><?php p($l->t('This folder is too large to download as ZIP. Please download the files individually.')); ?></p>
	<?php elseif ($state === 'request'): ?>
		<?php if ($pending === ''): ?>
			<h3><?php p($_['publicHeading']); ?></h3>
			<p><?php p($_['publicIntro']); ?></p>
		<?php if (!empty($_['customMessage'])): ?><p class="otp-share-custom-message"><?php p($_['customMessage']); ?></p><?php endif; ?>
			<?php if (!empty($_['recipientsHint'])): ?>
				<p class="otp-share-recipients-hint"><?php p($l->t('This link is restricted to: %s. Only these recipients can request a code.', [$_['recipientsHint']])); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php p($_['requestUrl']); ?>">
				<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken'] ?? ''); ?>">
				<label for="otp-email"><?php p($l->t('Email address')); ?></label>
				<input id="otp-email" type="email" name="email" required autocomplete="email" placeholder="<?php p($l->t('you@company.com')); ?>">
				<button type="submit" class="primary"><?php p($l->t('Send code')); ?></button>
			</form>
		<?php else: ?>
			<h3><?php p($l->t('Enter the code')); ?></h3>
			<p><?php p($l->t('We sent a code to %s. It is valid for a few minutes.', [$pending])); ?></p>
			<?php if (!empty($_['codeError'])): ?>
				<p class="otp-share-error"><?php p($_['codeError']); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php p($_['verifyUrl']); ?>">
				<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken'] ?? ''); ?>">
				<input type="hidden" name="email" value="<?php p($pending); ?>">
				<label for="otp-code"><?php p($l->t('Verification code')); ?></label>
				<input id="otp-code" type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" placeholder="<?php p($l->t('123456')); ?>">
				<button type="submit" class="primary"><?php p($l->t('Verify and open')); ?></button>
			</form>
			<p class="otp-share-hint">
				<a href="<?php p($_['changeEmailUrl']); ?>"><?php p($l->t('Use a different email address')); ?></a>
				· <?php p($l->t('Did not get a code? Check your spam folder, then request a new one.')); ?>
			</p>
			<form method="post" action="<?php p($_['requestUrl']); ?>">
				<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken'] ?? ''); ?>">
				<input type="hidden" name="email" value="<?php p($pending); ?>">
				<button type="submit"><?php p($l->t('Send a new code')); ?></button>
			</form>
		<?php endif; ?>
	<?php elseif ($state === 'browse'): ?>
		<p class="otp-share-verified"><?php p($l->t('Verified as %s', [$_['email']])); ?></p>
		<h3><?php p($_['name']); ?></h3>
		<?php if (!empty($_['parentPath'])): ?>
			<p><a class="button" href="<?php p($_['parentUrl']); ?>"><?php p($l->t('Back')); ?></a></p>
		<?php endif; ?>
		<p><a class="button primary" href="<?php p($_['zipUrl']); ?>"><?php p($l->t('Download folder (ZIP)')); ?></a></p>
		<table class="otp-share-files">
			<thead><tr><th><?php p($l->t('Name')); ?></th><th class="otp-share-size"><?php p($l->t('Size')); ?></th></tr></thead>
			<tbody>
			<?php foreach (($_['entries'] ?? []) as $entry): ?>
				<tr>
					<td class="otp-share-name"><?php if ($entry['isFolder']): ?>📁<?php else: ?>📄<?php endif; ?> <a href="<?php p($entry['url']); ?>"><?php p($entry['name']); ?></a></td>
					<td class="otp-share-size"><?php p($humanSize($entry['size'] ?? 0)); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
<?php endif; ?>
