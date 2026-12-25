<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

return [
	'routes' => [
		// Public OTP-gated share pages
		['name' => 'public#show', 'url' => '/s/{token}', 'verb' => 'GET'],
		['name' => 'public#requestCode', 'url' => '/s/{token}/request-code', 'verb' => 'POST'],
		['name' => 'public#verifyCode', 'url' => '/s/{token}/verify', 'verb' => 'POST'],
		['name' => 'public#download', 'url' => '/s/{token}/download', 'verb' => 'GET'],
		['name' => 'public#downloadZip', 'url' => '/s/{token}/download-zip', 'verb' => 'GET'],
		// Authenticated management API used by the Files sidebar
		['name' => 'share#create', 'url' => '/api/links', 'verb' => 'POST'],
		['name' => 'share#index', 'url' => '/api/links', 'verb' => 'GET'],
		['name' => 'share#destroy', 'url' => '/api/links/{id}', 'verb' => 'DELETE'],
	],
];
