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
?>
<div class="otp-share-box<?php p($state === 'browse' ? ' otp-share-box-wide' : ''); ?>">
	<h2><?php p($l->t('OTP Share')); ?></h2>
	<?php if ($state === 'request' || $state === 'browse'): ?>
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
			<form method="post" action="<?php p($_['requestUrl']); ?>">
				<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken'] ?? ''); ?>">
				<label for="otp-share-email"><?php p($l->t('Your email address')); ?></label>
				<input id="otp-share-email" type="email" name="email" required autocomplete="email" placeholder="name@example.com" autofocus>
				<button type="submit" class="primary otp-share-primary"><?php p($l->t('Send code to this email')); ?></button>
			</form>
			<p class="otp-share-hint"><?php p($_['publicHelp']); ?></p>
		<?php else: ?>
			<h3><?php p($l->t('Enter the code from your email')); ?></h3>
			<?php if (($_['message'] ?? null) === 'failed'): ?>
				<p class="otp-share-error"><?php p($l->t('The code was not accepted. Request a new code and try again.')); ?></p>
			<?php else: ?>
				<p class="otp-share-notice"><?php p($l->t('If the address is approved, a code has been sent. Check your inbox, including the spam folder.')); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php p($_['verifyUrl']); ?>">
				<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken'] ?? ''); ?>">
				<input type="hidden" name="email" value="<?php p($pending); ?>">
				<p class="otp-share-hint"><?php p($l->t('Code sent to %s', [$pending])); ?></p>
				<label for="otp-share-code"><?php p($l->t('One-time code')); ?></label>
				<input id="otp-share-code" class="otp-share-code-input" type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" maxlength="10" autofocus>
				<button type="submit" class="primary otp-share-primary"><?php p($l->t('Open shared file')); ?></button>
			</form>
			<div class="otp-share-secondary-actions">
				<form method="post" action="<?php p($_['requestUrl']); ?>" class="otp-share-secondary-form">
					<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken'] ?? ''); ?>">
					<input type="hidden" name="email" value="<?php p($pending); ?>">
					<button type="submit" class="otp-share-secondary"><?php p($l->t('Send a new code')); ?></button>
				</form>
				<form method="post" action="<?php p($_['changeEmailUrl']); ?>" class="otp-share-secondary-form">
					<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken'] ?? ''); ?>">
					<button type="submit" class="otp-share-secondary"><?php p($l->t('Use a different email')); ?></button>
				</form>
			</div>
			<p class="otp-share-hint"><?php p($_['publicHelp']); ?></p>
		<?php endif; ?>
	<?php elseif ($state === 'browse'): ?>
		<p class="otp-share-hint"><?php p($l->t('Verified as %s', [$_['email']])); ?></p>
		<div class="otp-share-file-head">
			<h3><?php p($_['isFolder'] ? '📁 ' : '📄 '); ?><?php p($_['name']); ?></h3>
			<?php if (!$_['isFolder']): ?>
				<a class="button primary" href="<?php p($_['downloadUrl']); ?>"><?php p($l->t('Download')); ?></a>
			<?php endif; ?>
		</div>
		<?php if ($_['parentPath'] !== null): ?>
			<p><a href="<?php p($_['parentUrl']); ?>"><?php p($l->t('← Back')); ?></a></p>
		<?php endif; ?>
		<?php if ($_['isFolder']): ?>
			<p><a class="button" href="<?php p($_['zipUrl']); ?>"><?php p($l->t('Download folder as ZIP')); ?></a></p>
			<?php if (empty($_['entries'])): ?>
				<p><?php p($l->t('This folder is empty.')); ?></p>
			<?php else: ?>
				<ul class="otp-share-list">
					<?php foreach ($_['entries'] as $entry): ?>
						<li>
							<a href="<?php p($entry['url']); ?>"><?php p($entry['isFolder'] ? '📁 ' : '📄 '); ?><?php p($entry['name']); ?></a>
							<?php if (!$entry['isFolder']): ?>
								<span class="otp-share-hint">(<?php p(number_format((int)$entry['size'])); ?> B)</span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php elseif (($_['previewKind'] ?? null) === 'image'): ?>
			<div class="otp-share-preview"><img src="<?php p($_['previewUrl']); ?>" alt="<?php p($_['name']); ?>"></div>
		<?php elseif (($_['previewKind'] ?? null) === 'pdf' || ($_['previewKind'] ?? null) === 'text'): ?>
			<div class="otp-share-preview"><iframe src="<?php p($_['previewUrl']); ?>" title="<?php p($_['name']); ?>"<?php if (($_['previewKind'] ?? null) === 'text'): ?> sandbox=""<?php endif; ?>></iframe></div>
		<?php elseif (($_['previewKind'] ?? null) === 'video'): ?>
			<div class="otp-share-preview"><video controls preload="metadata" src="<?php p($_['previewUrl']); ?>"></video></div>
		<?php elseif (($_['previewKind'] ?? null) === 'audio'): ?>
			<div class="otp-share-preview"><audio controls preload="metadata" src="<?php p($_['previewUrl']); ?>"></audio></div>
		<?php else: ?>
			<div class="otp-share-preview otp-share-preview-none">
				<p><?php p($l->t('Preview is not available for this file type.')); ?></p>
				<p class="otp-share-hint"><?php p($l->t('Download the file to open it on your device.')); ?></p>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</div>
