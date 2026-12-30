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
$links = $_['links'] ?? [];$formatTime = $_['formatTime'];
$actionLabels = [
	'created' => $l->t('Link created'),
	'revoked' => $l->t('Link revoked'),
	'code_requested' => $l->t('Code requested'),
	'code_request_rejected' => $l->t('Code request rejected'),
	'verified' => $l->t('Verified'),
	'code_verified' => $l->t('Verified'),
	'verify_failed' => $l->t('Verification failed'),
	'verify_locked' => $l->t('Verification locked'),
	'link_viewed' => $l->t('Link viewed'),
	'view' => $l->t('Viewed'),
	'download' => $l->t('Downloaded'),
	'zip' => $l->t('ZIP downloaded'),
	'zip_downloaded' => $l->t('ZIP downloaded'),
];
?>
<div class="otp-share-manage">
	<h2><?php p($l->t('My OTP share links')); ?></h2>
	<p class="otp-share-hint"><?php p($l->t('Links you created from the Files sidebar. Recipients must verify an email address at an approved domain before they can view or download. Each link is shown only once, at creation in the Files sidebar, so it cannot be copied again here.')); ?></p>
	<label class="otp-share-search">
		<span><?php p($l->t('Search by file name')); ?></span>
		<input type="search" data-otp-search placeholder="<?php p($l->t('Search by file name…')); ?>">
	</label>
	<?php if (empty($links)): ?>
		<p><?php p($l->t('You have not created any OTP share links yet. Open a file in Files and use the OTP Share tab in the sidebar.')); ?></p>
	<?php endif; ?>
	<p class="otp-share-hint" data-otp-no-results hidden><?php p($l->t('No links match your search.')); ?></p>
	<?php foreach ($links as $link): ?>
		<?php
		$summary = $link['summary'] ?? [];
		$totals = $summary['totals'] ?? [];
		$integrity = $link['integrity'] ?? null;
		$audit = $link['audit'] ?? [];
		$byPerson = $summary['byPerson'] ?? [];
		$eventTypes = [];
		$days = [];
		foreach ($audit as $entry) {
			$eventTypes[$entry['action']] = true;
			$days[substr($formatTime((int)$entry['createdAt']), 0, 10)][] = $entry;
		}
		?>
		<section class="otp-share-card otp-share-card-compact" data-link-id="<?php p((string)$link['id']); ?>" data-file-name="<?php p(strtolower((string)$link['fileName'])); ?>">
			<header class="otp-share-card-head">
				<strong><?php p($link['isFolder'] ? '📁 ' : '📄 '); ?><?php p($link['fileName']); ?></strong>
				<span class="otp-share-status otp-share-status-<?php p($link['status']); ?>"><?php p($l->t(ucfirst($link['status']))); ?></span>
				<?php if ($integrity !== null): ?>
					<span class="otp-share-integrity-badge<?php p(!empty($integrity['ok']) ? '' : ' is-bad'); ?>"><?php p(!empty($integrity['ok']) ? $l->t('Integrity ✓ verified') : $l->t('Integrity ✗ check failed')); ?></span>
				<?php endif; ?>
			</header>
			<p class="otp-share-hint otp-share-card-meta">
				<?php p($l->t('Created %s', [$formatTime((int)$link['createdAt'])])); ?> ·
				<?php if ($link['expiresAt'] === null): ?><?php p($l->t('Never expires')); ?><?php else: ?><?php p($l->t('Expires %s', [$formatTime((int)$link['expiresAt'])])); ?><?php endif; ?>
			</p>
			<p class="otp-share-hint otp-share-recipients"><?php if (!empty($link['recipients'])): ?><?php p($l->t('Restricted to: %s', [$link['recipients']])); ?><?php else: ?><?php p($l->t('Allowed domains (admin): %s', [!empty($link['allowedDomains']) ? implode(', ', $link['allowedDomains']) : $l->t('none configured')])); ?><?php endif; ?></p>
			<div class="otp-share-summary">
				<span class="otp-share-summary-chip"><strong><?php p((string)($totals['views'] ?? 0)); ?></strong> <?php p($l->t('views')); ?></span>
				<span class="otp-share-summary-chip"><strong><?php p((string)($summary['uniquePeople'] ?? 0)); ?></strong> <?php p($l->t('people')); ?></span>
				<span class="otp-share-summary-chip"><strong><?php p((string)($totals['downloads'] ?? 0)); ?></strong> <?php p($l->t('downloads')); ?></span>
				<span class="otp-share-summary-chip"><strong><?php p((string)($totals['zipDownloads'] ?? 0)); ?></strong> <?php p($l->t('ZIP')); ?></span>
			</div>
			<details class="otp-share-history-details">
				<summary><?php p($l->t('History')); ?> (<?php p((string)count($audit)); ?>)</summary>
				<?php if (!empty($byPerson)): ?>
					<div class="otp-share-table-wrap">
						<table class="otp-share-table">
							<thead><tr>
								<th><?php p($l->t('Person')); ?></th><th><?php p($l->t('Views')); ?></th>
								<th><?php p($l->t('Downloads')); ?></th><th><?php p($l->t('ZIP')); ?></th><th><?php p($l->t('Last seen')); ?></th>
							</tr></thead>
							<tbody>
							<?php foreach ($byPerson as $person): ?>
								<tr>
									<td><?php p($person['email'] ?? $l->t('Unknown')); ?></td>
									<td><?php p((string)($person['views'] ?? 0)); ?></td>
									<td><?php p((string)($person['downloads'] ?? 0)); ?></td>
									<td><?php p((string)($person['zipDownloads'] ?? 0)); ?></td>
									<td><?php p(!empty($person['lastSeen']) ? $formatTime((int)$person['lastSeen']) : '—'); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
				<div class="otp-share-history-tools">
					<label><?php p($l->t('Event')); ?>
						<select data-otp-filter>
							<option value="all"><?php p($l->t('All events')); ?></option>
							<?php foreach (array_keys($eventTypes) as $type): ?>
								<option value="<?php p($type); ?>"><?php p($actionLabels[$type] ?? $type); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<button type="button" data-otp-export="<?php p((string)$link['id']); ?>"><?php p($l->t('Export CSV')); ?></button>
				</div>
				<?php if (empty($audit)): ?>
					<p class="otp-share-hint"><?php p($l->t('No activity yet.')); ?></p>
				<?php endif; ?>
				<?php foreach ($days as $day => $entries): ?>
					<div class="otp-share-day" data-otp-day>
						<h4><?php p($day); ?></h4>
						<ul class="otp-share-timeline">
						<?php foreach ($entries as $entry): ?>
							<li data-otp-event="<?php p($entry['action']); ?>">
								<span class="otp-share-event-time"><?php p($formatTime((int)$entry['createdAt'])); ?></span>
								<strong><?php p($actionLabels[$entry['action']] ?? $entry['action']); ?></strong>
								<?php if (!empty($entry['email'])): ?><span><?php p($entry['email']); ?></span><?php endif; ?>
								<?php if (!empty($entry['filePath'])): ?><span class="otp-share-hint"><?php p($entry['filePath']); ?></span><?php endif; ?>
								<?php if (!empty($entry['detail'])): ?><span class="otp-share-hint"><?php p($entry['detail']); ?></span><?php endif; ?>
								<?php if (!empty($entry['ip'])): ?><span class="otp-share-hint"><?php p($entry['ip']); ?></span><?php endif; ?>
								<?php if (!empty($entry['userAgent'])): ?><span class="otp-share-hint otp-share-ua"><?php p($entry['userAgent']); ?></span><?php endif; ?>
							</li>
						<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</details>
			<?php if ($link['status'] === 'active'): ?>
				<button type="button" class="otp-share-revoke" data-otp-revoke="<?php p((string)$link['id']); ?>"><?php p($l->t('Revoke link')); ?></button>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</div>
