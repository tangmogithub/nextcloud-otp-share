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
$token = $_['token'] ?? '';
?>
<div class="otp-share-box">
	<h2><?php p($l->t('OTP Share')); ?></h2>

	<?php if ($state === 'invalid'): ?>
		<p><?php p($l->t('This link is invalid, expired or has been revoked.')); ?></p>

	<?php elseif ($state === 'tooLarge'): ?>
		<p><?php p($l->t('This folder is too large to download as ZIP. Please download the files individually.')); ?></p>

	<?php elseif ($state === 'request'): ?>
		<?php $pending = $_['email'] ?? $_['pendingEmail'] ?? ''; ?>
		<?php if ($pending === ''): ?>
			<p>
				<?php p($l->t('This file is shared with people who can read email at an approved domain. Enter your email address to receive a one-time code.')); ?>
			</p>
			<?php if (!empty($_['domains'])): ?>
				<p class="otp-share-hint">
					<?php p($l->t('Approved domains: %s', [implode(', ', $_['domains'])])); ?>
				</p>
			<?php endif; ?>
			<form method="post" action="<?php p($_['requestUrl']); ?>">
				<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken'] ?? ''); ?>">
				<label>
					<?php p($l->t('Email address')); ?>
					<input type="email" name="email" required autocomplete="email" autofocus>
				</label>
				<button type="submit" class="primary"><?php p($l->t('Send code')); ?></button>
			</form>
		<?php else: ?>
			<?php if (($_['message'] ?? null) === 'failed'): ?>
				<p class="otp-share-error"><?php p($l->t('The code was not accepted. Request a new code and try again.')); ?></p>
			<?php else: ?>
				<p class="otp-share-notice"><?php p($l->t('If the address is approved, a code has been sent. Check your inbox.')); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php p($_['verifyUrl']); ?>">
				<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken'] ?? ''); ?>">
				<input type="hidden" name="email" value="<?php p($pending); ?>">
				<p class="otp-share-hint"><?php p($l->t('Code sent to %s', [$pending])); ?></p>
				<label>
					<?php p($l->t('One-time code')); ?>
					<input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code"
						pattern="[0-9]*" maxlength="10" autofocus>
				</label>
				<button type="submit" class="primary"><?php p($l->t('Open shared file')); ?></button>
			</form>
			<form method="post" action="<?php p($_['requestUrl']); ?>">
				<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken'] ?? ''); ?>">
				<input type="hidden" name="email" value="<?php p($pending); ?>">
				<button type="submit"><?php p($l->t('Send a new code')); ?></button>
			</form>
		<?php endif; ?>

	<?php elseif ($state === 'browse'): ?>
		<p class="otp-share-hint">
			<?php p($l->t('Verified as %s', [$_['email']])); ?>
		</p>
		<h3><?php p($_['name']); ?></h3>

		<?php if ($_['parentPath'] !== null): ?>
			<p>
				<a href="<?php p($_['parentUrl']); ?>">
					<?php p($l->t('← Back')); ?>
				</a>
			</p>
		<?php endif; ?>

		<?php if ($_['isFolder']): ?>
			<p>
				<a class="button" href="<?php p($_['zipUrl']); ?>"><?php p($l->t('Download folder as ZIP')); ?></a>
			</p>
			<?php if (empty($_['entries'])): ?>
				<p><?php p($l->t('This folder is empty.')); ?></p>
			<?php else: ?>
				<ul class="otp-share-list">
					<?php foreach ($_['entries'] as $entry): ?>
						<li>
							<?php if ($entry['isFolder']): ?>
								<a href="<?php p($entry['url']); ?>">
									📁 <?php p($entry['name']); ?>
								</a>
							<?php else: ?>
								<a href="<?php p($entry['url']); ?>">
									📄 <?php p($entry['name']); ?>
								</a>
								<span class="otp-share-hint">(<?php p(number_format((int)$entry['size'])); ?> B)</span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php else: ?>
			<p>
				<a class="button primary" href="<?php p($_['downloadUrl']); ?>"><?php p($l->t('Download')); ?></a>
			</p>
		<?php endif; ?>
	<?php endif; ?>
</div>
