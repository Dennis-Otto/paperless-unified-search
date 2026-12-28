<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Controller;

use OCA\PaperlessUnifiedSearch\Service\DocumentDetails;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * What Paperless knows about the document of a file, for the tab in the sidebar of Files
 * (js/sidebar.js). Every user who signed in may ask, about any file: DocumentDetails decides
 * what the answer tells them. PersonalSettingsControllerRoutesTest holds the route to the same
 * checks of Nextcloud as those of the personal settings.
 *
 * @psalm-import-type Document from DocumentDetails
 */
final class FileDocumentController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private DocumentDetails $details,
		private IUserSession $userSession,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * The document of the file with this ID as its state, document, none or away, and the
	 * document itself. The answer is for this user alone, so no cache on its way may keep it:
	 * Nextcloud says no-store of every answer that names no time to keep it, which the
	 * end-to-end tests check.
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{state: DocumentDetails::NONE|DocumentDetails::AWAY}|array{state: DocumentDetails::DOCUMENT, document: Document}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{state: DocumentDetails::NONE}, array{}>
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/files/{fileId}/document', requirements: ['fileId' => '\d+'])]
	public function show(int $fileId): JSONResponse {
		$user = $this->userSession->getUser();

		// Nextcloud lets no request without a login reach the route.
		return $user === null
			? new JSONResponse(['state' => DocumentDetails::NONE], Http::STATUS_UNAUTHORIZED)
			: new JSONResponse($this->details->of($user, $fileId));
	}
}
