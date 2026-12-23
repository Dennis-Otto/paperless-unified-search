<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Exception;

/**
 * What is wrong with a setting that an administrator entered. The settings name each
 * problem with a message of its own and answer it as its code.
 */
enum SettingProblem: string {
	/** The URL is none, or its host or its port is invalid. */
	case InvalidUrl = 'invalid_url';
	/** The URL uses neither HTTP nor HTTPS. */
	case UnsupportedScheme = 'unsupported_scheme';
	/** The URL carries credentials, a query or a fragment. */
	case UrlWithExtras = 'url_extras';
	/** The internationalized name of the host has no ASCII form here. */
	case HostNotAscii = 'host_not_ascii';
	/** No token was entered, and none is stored. */
	case TokenRequired = 'token_required';
	/** The token was left blank for another server than the stored one. */
	case TokenForOtherServer = 'token_for_other_server';
	/** No account has the ID entered as the archive account. */
	case UnknownArchiveAccount = 'unknown_archive_account';
	/** The address of Paperless in the browser is none of the web, or carries more. */
	case InvalidPublicUrl = 'invalid_public_url';
	/** No group has the ID entered for the link to Paperless. */
	case UnknownLinkGroup = 'unknown_link_group';
	/** No token of a superuser was entered to create the search account with. */
	case SuperuserTokenRequired = 'superuser_token_required';
	/** The token entered to create the search account belongs to no superuser of Paperless. */
	case NotSuperuser = 'not_superuser';
	/** Paperless has a user of the name of the search account already, which stays as it is. */
	case SearchAccountExists = 'search_account_exists';
	/** Paperless has a workflow of the name of the one that the set-up adds, which stays as it is. */
	case SearchWorkflowExists = 'search_workflow_exists';
}
