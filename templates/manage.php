<?php
/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
style('otp_share', 'style');
script('otp_share', 'manage');
$links = $_['links'] ?? [];
$actionLabels = [
	'code_requested' => $l->t('Code requested'),
	'code_request_rejected' => $l->t('Code request rejected'),
	'verified' => $l->t('Verified'),
	'verify_failed' => $l->t('Verification failed'),
	'verify_locked' => $l->t('Verification locked'),
	'view' => $l->t('Viewed'),
	'download' => $l->t('Downloaded'),
];
?>
<div class="otp-share-manage">
	<h2><?php p($l->t('My OTP share links')); ?></h2>
	<p class="otp-share-hint"><?php p($l->t('Links you created from the Files sidebar. Recipients must verify an email address at an approved domain before they can open the file.')); ?></p>
	<?php if (empty($links)): ?>
		<p><?php p($l->t('You have not created any OTP share links yet. Open a file in Files and use the OTP Share tab in the sidebar.')); ?></p>
	<?php endif; ?>
	<?php foreach ($links as $link): ?>
		<section class="otp-share-card" data-link-id="<?php p((string)$link['id']); ?>">
			<header class="otp-share-card-head">
				<strong><?php p($link['isFolder'] ? '📁 ' : '📄 '); ?><?php p($link['fileName']); ?></strong>
				<span class="otp-share-status otp-share-status-<?php p($link['status']); ?>"><?php p($l->t(ucfirst($link['status']))); ?></span>
			</header>
			<p class="otp-share-hint">
				<?php p($l->t('Created %s', [date('Y-m-d H:i', (int)$link['createdAt'])])); ?> ·
				<?php if ($link['expiresAt'] === null): ?><?php p($l->t('Never expires')); ?><?php else: ?><?php p($l->t('Expires %s', [date('Y-m-d H:i', (int)$link['expiresAt'])])); ?><?php endif; ?> ·
				<?php p($l->t('%s download(s)', [(int)$link['downloadCount']])); ?>
			</p>
			<?php if (!empty($link['audit'])): ?>
				<details>
					<summary><?php p($l->t('History (%s)', [count($link['audit'])])); ?></summary>
					<table class="otp-share-audit">
						<thead><tr><th><?php p($l->t('Time')); ?></th><th><?php p($l->t('Event')); ?></th><th><?php p($l->t('Email')); ?></th></tr></thead>
						<tbody>
						<?php foreach ($link['audit'] as $entry): ?>
							<tr>
								<td><?php p(date('Y-m-d H:i:s', (int)$entry['createdAt'])); ?></td>
								<td><?php p($actionLabels[$entry['action']] ?? $entry['action']); ?></td>
								<td><?php p($entry['email']); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</details>
			<?php else: ?>
				<p class="otp-share-hint"><?php p($l->t('No activity yet.')); ?></p>
			<?php endif; ?>
			<?php if ($link['status'] === 'active'): ?>
				<p><button type="button" class="otp-share-revoke" data-revoke="<?php p((string)$link['id']); ?>"><?php p($l->t('Revoke link')); ?></button></p>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</div>
