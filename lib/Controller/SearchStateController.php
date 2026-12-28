<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Controller;

use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\SearchDiagnostics;
use OCA\PaperlessUnifiedSearch\Service\SearchRest;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Whether the search in Paperless works, for the dialog of Find similar documents in
 * Paperless: the search of Nextcloud has no notice of a search that failed, so a page of
 * results without any looks the same as one of a Paperless that is down. Every user who signed
 * in may ask, as every one of them may search; PersonalSettingsControllerRoutesTest holds it to
 * the same checks of Nextcloud as the routes of the personal settings.
 */
final class SearchStateController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private ConfigService $configService,
		private SearchDiagnostics $diagnostics,
		private SearchRest $rest,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Whether searches fail now: the last one failed and none has worked since, or they rest
	 * after one that got no answer, while the history waits to write the failure. It says
	 * neither what failed nor who searched for what.
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{fails: bool}, array{}>
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/search/state')]
	public function show(): JSONResponse {
		$fails = $this->rest->isResting($this->configService->getUrl())
			|| $this->diagnostics->getHistory()?->awaitsRecovery() === true;

		return new JSONResponse(['fails' => $fails]);
	}
}
