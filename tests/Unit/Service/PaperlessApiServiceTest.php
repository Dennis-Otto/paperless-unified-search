<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use DateTimeImmutable;
use JsonException;
use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessQueryRejected;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Exception\RequestFailure;
use OCA\PaperlessUnifiedSearch\Model\TokenWarning;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\SearchDiagnostics;
use OCA\PaperlessUnifiedSearch\Service\SearchRest;
use OCA\PaperlessUnifiedSearch\Tests\Unit\JsonErrors;
use OCA\PaperlessUnifiedSearch\Tests\Unit\MemoryAppConfig;
use OCA\PaperlessUnifiedSearch\Tests\Unit\MemoryCache;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\Http\Client\LocalServerException;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IUserManager;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;
use SensitiveParameter;
use Throwable;
use UnexpectedValueException;

final class PaperlessApiServiceTest extends TestCase {
	use JsonErrors;

	private const NOW = 1791500000;
	private const NO_DOCUMENTS = '{"count":0,"next":null,"results":[]}';

	/** The answer of Paperless without documents, as the app reads it. */
	private const NO_RESULTS = ['count' => 0, 'next' => null, 'results' => []];
	private const FIELDS = 'id,title,created,correspondent,document_type,tags,owner,__search_hit__';
	/** The headers of an answer of Paperless 3.3.0, as it names its version. */
	private const PAPERLESS_3 = ['X-Version' => '3.3.0', 'X-Api-Version' => '10'];
	private const PAPERLESS_2 = ['X-Version' => '2.20.13', 'X-Api-Version' => '9'];
	private const SEARCH_ERROR = 'Error listing search results, check logs for more detail.';
	/** What Paperless-ngx 3.5.0 answers a host name that it doesn't allow: the plain page of Django, 143 bytes. */
	private const DISALLOWED_HOST = "\n<!doctype html>\n<html lang=\"en\">\n<head>\n  <title>Bad Request (400)</title>\n</head>\n<body>\n  <h1>Bad Request (400)</h1><p></p>\n</body>\n</html>\n";
	/** The keys of the version of Paperless and of its API, as the app stores them. */
	private const VERSION_KEYS = [AppConstants::APP_ID . '.paperless_version', AppConstants::APP_ID . '.paperless_api_version'];
	/**
	 * The answer of /api/ui_settings/ to the token of an account that may view documents,
	 * correspondents, document types, tags, notes, users, custom fields and its UI settings, and nothing
	 * else, as Paperless-ngx 3.3.1 sends it, without the settings of the UI.
	 */
	private const VIEWER = '{"user":{"id":3,"username":"nextcloud","is_staff":false,"is_superuser":false,"groups":[]},"settings":{},"permissions":["view_document","view_correspondent","view_documenttype","view_tag","view_note","view_user","view_customfield","view_uisettings"]}';

	/** The first document of the test of the connection, of three that the account may view. */
	private const FIRST_DOCUMENT = '{"count":3,"next":null,"results":[{"id":3}]}';

	/** The newest documents, with the IDs of their correspondents and types. */
	private const NEWEST = '{"count":3,"next":null,"results":[{"id":3,"correspondent":7,"document_type":2},{"id":2,"correspondent":7,"document_type":null},{"id":1,"correspondent":8}]}';

	/** The list of the type of the newest documents. */
	private const NEWEST_TYPE = '{"count":1,"next":null,"results":[{"id":2,"name":"Two"}]}';

	/** The same of a superuser, abridged: Paperless names every permission of Django. */
	private const SUPERUSER = '{"user":{"id":1,"username":"admin","is_staff":true,"is_superuser":true,"groups":[]},"settings":{},"permissions":["add_document","change_document","delete_document","view_document","view_correspondent","view_documenttype","view_tag","view_uisettings"]}';

	/** How Paperless 3.3.0 refuses the query created:[2026 to, measured. */
	private const INVALID_DATE = '{"query":["Invalid date value \'[2026\' for field \'created\'."]}';

	/** The configuration of the apps, with the settings and what the app stores. */
	private MemoryAppConfig $config;

	/** @var list<float> the seconds that the clock reads one after the other, before it stands still at NOW */
	private array $readings = [];

	/** The distributed cache of Nextcloud, with the rest of the search. */
	private MemoryCache $cache;

	protected function setUp(): void {
		$this->config = new MemoryAppConfig();
		$this->cache = new MemoryCache(static fn (): int => self::NOW);
	}

	/**
	 * The connection test needs no field of the document, so Paperless sends none but its ID.
	 * Then it asks what the account of the token may do, with the same settings and a
	 * shorter time.
	 */
	public function testTheConnectionTestAsksForOneDocumentWithTheGivenSettings(): void {
		$headers = [
			'Authorization' => 'Token TEST_VALUE',
			'Accept' => 'application/json; version=9',
			'User-Agent' => 'Nextcloud-Paperless-Unified-Search/0.5.1',
		];
		$requests = [];
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(2))
			->method('get')
			->willReturnCallback(function (string $url, array $options) use (&$requests): IResponse {
				$requests[] = [$url, $options];

				return $this->response(200, count($requests) === 1 ? self::NO_DOCUMENTS : self::VIEWER);
			});

		$this->service($client, '', null, true)->probe('https://paperless.example.com/', 'TEST_VALUE', false);

		self::assertSame([
			['https://paperless.example.com/api/documents/', [
				'headers' => $headers,
				'connect_timeout' => 3,
				'timeout' => 10,
				'http_errors' => false,
				'query' => ['page' => 1, 'page_size' => 1, 'fields' => 'id'],
				'nextcloud' => ['allow_local_address' => false],
			]],
			['https://paperless.example.com/api/ui_settings/', [
				'headers' => $headers,
				'connect_timeout' => 3,
				'timeout' => 3,
				'http_errors' => false,
				'query' => [],
				'nextcloud' => ['allow_local_address' => false],
			]],
		], $requests);
	}

	/**
	 * The test of a connection allows the local network as the form says, not as the
	 * stored settings do (#117), for both of its requests.
	 */
	public function testTheConnectionTestAllowsTheLocalNetworkAsTheFormSays(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(2))
			->method('get')
			->with(self::stringStartsWith('http://paperless_ngx:8000/api/'), self::callback(
				static fn (array $options): bool => $options['nextcloud'] === ['allow_local_address' => true]
					&& $options['allow_redirects'] === false,
			))
			->willReturn($this->response(200, self::NO_DOCUMENTS));

		$this->service($client, '', null, false)->probe('http://paperless_ngx:8000', 'TEST_VALUE', true);
	}

	/**
	 * @return array<string, array{bool, array<string, mixed>}>
	 */
	public static function localNetwork(): array {
		return [
			// Nextcloud then also follows a redirect anywhere unchecked, so the request
			// follows none.
			'allowed' => [true, ['nextcloud' => ['allow_local_address' => true], 'allow_redirects' => false]],
			// Nextcloud follows a redirect only to an address that it would reach as well.
			'not allowed' => [false, ['nextcloud' => ['allow_local_address' => false]]],
		];
	}

	/**
	 * Nextcloud refuses addresses of the local network to a request that doesn't allow
	 * them, unless config.php allows them to every request of every app (#117).
	 *
	 * @param array<string, mixed> $options
	 */
	#[DataProvider('localNetwork')]
	public function testSearchAllowsTheLocalNetworkAsTheSettingsSay(bool $allowLocal, array $options): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/documents/', self::callback(
				static fn (array $sent): bool => array_intersect_key($sent, ['nextcloud' => true, 'allow_redirects' => true]) === $options,
			))
			->willReturn($this->response(200, self::NO_DOCUMENTS));

		$this->service($client, allowLocal: $allowLocal)->searchDocuments('invoice', 1, 10);
	}

	/**
	 * @return array<string, array{Throwable}>
	 */
	public static function refusedAddresses(): array {
		$refused = new LocalServerException('Host "paperless-ngx" violates local access rules');

		return [
			'the error of Nextcloud' => [$refused],
			'the error of Nextcloud inside another error' => [new RuntimeException('The request failed.', 0, $refused)],
		];
	}

	/**
	 * Nextcloud refuses an address of the local network before any request leaves it, and
	 * would refuse it again (#117, #128).
	 */
	#[DataProvider('refusedAddresses')]
	public function testAnAddressThatNextcloudRefusesGetsNoSecondTry(Throwable $error): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->willThrowException($error);

		try {
			$this->service($client)->searchDocuments('invoice', 1, 10);
			self::fail('The refused address did not fail the search.');
		} catch (Throwable $exception) {
			self::assertSame($error, $exception);
		}
		self::assertNull($this->history());
	}

	/**
	 * @return array<string, array{int, int, int, int}>
	 */
	public static function pages(): array {
		return [
			'within the limits' => [2, 20, 2, 20],
			'page below one' => [0, 20, 1, 20],
			'page size below one' => [1, 0, 1, 1],
			'page size above fifty' => [1, 500, 1, 50],
		];
	}

	/**
	 * Without the fields, Paperless sends the whole OCR text of every document, its notes,
	 * custom fields, permissions and versions, half a megabyte for a long document.
	 */
	#[DataProvider('pages')]
	public function testSearchAsksPaperlessWithTheStoredSettingsWithinItsLimits(int $page, int $pageSize, int $expectedPage, int $expectedPageSize): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with(
				'https://paperless.example.com/api/documents/',
				self::callback(static fn (array $options): bool => $options['headers']['Authorization'] === 'Token TEST_VALUE'
					&& $options['query'] === [
						'query' => 'invoice',
						'page' => $expectedPage,
						'page_size' => $expectedPageSize,
						'fields' => 'id,title,created,correspondent,document_type,tags,owner,__search_hit__',
					]),
			)
			->willReturn($this->response(200, self::NO_DOCUMENTS));

		$this->service($client)->searchDocuments('invoice', $page, $pageSize);
	}

	/**
	 * @return array<string, array{array<string, mixed>, array{count: int, next: ?string, results: list<array<array-key, mixed>>}}>
	 */
	public static function answers(): array {
		return [
			'complete answer' => [
				['count' => 3, 'next' => 'https://paperless.example.com/api/documents/?page=2', 'results' => [['id' => 1], ['id' => 2]]],
				['count' => 3, 'next' => 'https://paperless.example.com/api/documents/?page=2', 'results' => [['id' => 1], ['id' => 2]]],
			],
			'count as text' => [
				['count' => '3', 'next' => null, 'results' => [['id' => 1]]],
				['count' => 3, 'next' => null, 'results' => [['id' => 1]]],
			],
			'no count and no next page' => [
				['results' => [['id' => 1], ['id' => 2]]],
				['count' => 2, 'next' => null, 'results' => [['id' => 1], ['id' => 2]]],
			],
			'count and next page of the wrong type' => [
				['count' => 'many', 'next' => 2, 'results' => [['id' => 1]]],
				['count' => 1, 'next' => null, 'results' => [['id' => 1]]],
			],
			'results that are no documents' => [
				['count' => 4, 'next' => null, 'results' => [['id' => 1], 'invoice', 42, null, ['id' => 2]]],
				['count' => 4, 'next' => null, 'results' => [['id' => 1], ['id' => 2]]],
			],
		];
	}

	/**
	 * @param array<string, mixed> $answer
	 * @param array{count: int, next: ?string, results: list<array<array-key, mixed>>} $expected
	 */
	#[DataProvider('answers')]
	public function testSearchReturnsTheDocumentsOfTheAnswer(array $answer, array $expected): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(200, json_encode($answer, JSON_THROW_ON_ERROR)));

		self::assertSame($expected, $this->service($client)->searchDocuments('invoice', 1, 10));
	}

	/**
	 * @return array<string, array{int}>
	 */
	public static function successfulStatuses(): array {
		return [
			'OK' => [200],
			'the last status of success' => [299],
		];
	}

	#[DataProvider('successfulStatuses')]
	public function testEveryStatusOfSuccessBringsTheDocuments(int $status): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response($status, '{"count":1,"next":null,"results":[{"id":7}]}'));

		self::assertSame(['count' => 1, 'next' => null, 'results' => [['id' => 7]]], $this->service($client)->searchDocuments('invoice', 1, 10));
	}

	/**
	 * @return array<string, array{string, ?string}>
	 */
	public static function missingSettings(): array {
		return [
			'no URL' => ['', 'TEST_VALUE'],
			'no token' => ['https://paperless.example.com', null],
		];
	}

	#[DataProvider('missingSettings')]
	public function testSearchNeedsTheSettingsBeforeAskingPaperless(string $url, ?string $token): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::never())->method('get');

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('Paperless is not configured.');

		$this->service($client, $url, $token)->searchDocuments('invoice', 1, 10);
	}

	/**
	 * @return array<string, array{int, ?string, RequestFailure, ?int, string}>
	 */
	public static function failures(): array {
		return [
			'informational status' => [100, self::NO_DOCUMENTS, RequestFailure::Http, 100, 'Paperless returned HTTP 100.'],
			'multiple choices' => [300, self::NO_DOCUMENTS, RequestFailure::Redirect, 300, 'Paperless returned HTTP 300.'],
			'redirect' => [302, '', RequestFailure::Redirect, 302, 'Paperless returned HTTP 302.'],
			'permanent redirect' => [301, '', RequestFailure::Redirect, 301, 'Paperless returned HTTP 301.'],
			'refused token' => [401, '{"detail":"Invalid token."}', RequestFailure::Unauthorized, 401, 'Paperless returned HTTP 401.'],
			'no permission' => [403, '{"detail":"You do not have permission to perform this action."}', RequestFailure::Unauthorized, 403, 'Paperless returned HTTP 403.'],
			'wrong path' => [404, '<html>Not found</html>', RequestFailure::NotFound, 404, 'Paperless returned HTTP 404.'],
			'an older Paperless' => [406, '', RequestFailure::UnsupportedVersion, 406, 'Paperless returned HTTP 406.'],
			'wrong request' => [400, '{"query":["Invalid."]}', RequestFailure::Http, 400, 'Paperless returned HTTP 400.'],
			'server error' => [500, '', RequestFailure::Http, 500, 'Paperless returned HTTP 500.'],
			'no body' => [200, null, RequestFailure::NotPaperless, null, 'Paperless returned an invalid response body.'],
			'no JSON' => [200, '<html>', RequestFailure::NotPaperless, null, 'Paperless returned no JSON: ' . self::jsonError('<html>')],
			'no object' => [200, '"ok"', RequestFailure::NotPaperless, null, 'Paperless returned an invalid document response.'],
			'no results' => [200, '{"count":0}', RequestFailure::NotPaperless, null, 'Paperless returned an invalid document response.'],
			'results that are no list' => [200, '{"results":"none"}', RequestFailure::NotPaperless, null, 'Paperless returned an invalid document response.'],
		];
	}

	/**
	 * Each wrong answer has a reason of its own, which the settings name with a message
	 * that says what to correct (#120).
	 */
	#[DataProvider('failures')]
	public function testAWrongAnswerOfPaperlessFailsWithItsReason(int $status, ?string $body, RequestFailure $reason, ?int $answeredStatus, string $message): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response($status, $body));

		$exception = $this->failedConnectionTest($client);

		// A test of the connection searches nothing: even an answer that refuses a query fails it.
		self::assertSame(PaperlessRequestException::class, $exception::class);
		self::assertSame($reason, $exception->reason);
		self::assertSame($answeredStatus, $exception->status);
		self::assertSame($message, $exception->getMessage());
	}

	public function testAnAnswerThatIsNoJsonKeepsTheErrorOfJson(): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(200, '<html>Sign in</html>'));

		self::assertInstanceOf(JsonException::class, $this->failedConnectionTest($client)->getPrevious());
	}

	/**
	 * @return array<string, array{Throwable, RequestFailure}>
	 */
	public static function errorsWithoutAnswer(): array {
		$localAddress = new LocalServerException('Host "paperless-ngx" violates local access rules');

		return [
			'an address that Nextcloud refuses' => [$localAddress, RequestFailure::LocalAddress],
			'an address that Nextcloud refuses, inside another error' => [new RuntimeException('The request failed.', 0, $localAddress), RequestFailure::LocalAddress],
			// The DNS pinning of Nextcloud, on by default, reports a name without a record
			// as a LocalServerException when the request doesn't allow local addresses.
			'a host without a record of DNS, found by Nextcloud' => [new LocalServerException('No DNS record found for paperless.invalid'), RequestFailure::UnknownHost],
			'a host without a record of DNS, inside another error' => [
				new RuntimeException('The request failed.', 0, new LocalServerException('No DNS record found for paperless.invalid')),
				RequestFailure::UnknownHost,
			],
			'an untrusted certificate' => [
				new RuntimeException('cURL error 60: SSL certificate problem: self-signed certificate (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for https://paperless.example.com/api/documents/?page=1&page_size=1&fields=id'),
				RequestFailure::Certificate,
			],
			'a certificate for another name' => [new RuntimeException('cURL error 51: SSL: no alternative certificate subject name matches target host name'), RequestFailure::Certificate],
			'a certificate of an unknown issuer' => [new RuntimeException('cURL error 83: SSL: issuer check failed'), RequestFailure::Certificate],
			'certificates that Nextcloud cannot read' => [new RuntimeException('cURL error 77: error setting certificate verify locations'), RequestFailure::Certificate],
			'a problem with a certificate of the client' => [new RuntimeException('cURL error 58: unable to set private key file'), RequestFailure::Handshake],
			'no common cipher' => [new RuntimeException('cURL error 59: failed setting cipher list'), RequestFailure::Handshake],
			'an error of cURL inside another error' => [new RuntimeException('The request failed.', 0, new RuntimeException('cURL error 60: SSL certificate problem')), RequestFailure::Certificate],
			'plain HTTP at the port of HTTPS' => [new RuntimeException('cURL error 35: OpenSSL/3.0.13: error:0A00010B:SSL routines::wrong version number'), RequestFailure::Handshake],
			'a host that does not resolve' => [new RuntimeException('cURL error 6: Could not resolve host: paperless.invalid'), RequestFailure::UnknownHost],
			// The name server took too long to deny a mistyped name, not Paperless to answer.
			'no address in time' => [new RuntimeException('cURL error 28: Resolving timed out after 3000 milliseconds'), RequestFailure::UnknownHost],
			'no answer in time' => [new RuntimeException('cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received'), RequestFailure::Timeout],
			'a refused connection' => [new RuntimeException('cURL error 7: Failed to connect to paperless.example.com port 443'), RequestFailure::Unreachable],
			'an error without a code of cURL' => [new RuntimeException('Network is down'), RequestFailure::Unreachable],
		];
	}

	/**
	 * A test of the connection that gets no answer names the cause, from the error of
	 * cURL, and keeps its message for the log (#120).
	 */
	#[DataProvider('errorsWithoutAnswer')]
	public function testAConnectionTestWithoutAnswerNamesItsCause(Throwable $error, RequestFailure $reason): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willThrowException($error);

		$exception = $this->failedConnectionTest($client);

		self::assertSame($reason, $exception->reason);
		self::assertNull($exception->status);
		self::assertSame($error->getMessage(), $exception->getMessage());
		self::assertSame($error, $exception->getPrevious());
	}

	/**
	 * A search keeps the error of a request without answer as it is, so that the history
	 * of problems names it, such as ConnectException.
	 */
	public function testASearchWithoutAnswerFailsWithTheErrorOfTheRequest(): void {
		$error = new RuntimeException('cURL error 7: Failed to connect');
		$client = $this->createStub(IClient::class);
		$client->method('get')->willThrowException($error);

		try {
			$this->service($client)->searchDocuments('invoice', 1, 10);
			self::fail('The search without answer did not fail.');
		} catch (Throwable $exception) {
			self::assertSame($error, $exception);
		}
	}

	/**
	 * @return array<string, array{Throwable}>
	 */
	public static function namesThatDidNotResolve(): array {
		$unknown = new LocalServerException('No DNS record found for paperless.example.com');

		return [
			'the error of Nextcloud' => [$unknown],
			'the error of Nextcloud inside another error' => [new RuntimeException('The request failed.', 0, $unknown)],
		];
	}

	/**
	 * With dns_pinning on, as by default, Nextcloud's own lookup reports a name that doesn't
	 * resolve with the exception of a local address. That one is no refused address, and a
	 * lookup that failed for a moment gets its second try as with cURL's error 6 (#133).
	 */
	#[DataProvider('namesThatDidNotResolve')]
	public function testANameThatNextcloudCouldNotResolveGetsASecondTry(Throwable $error): void {
		$answer = $this->response(200, '{"count":1,"next":null,"results":[{"id":7}]}');
		$calls = 0;
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(2))
			->method('get')
			->willReturnCallback(static function () use (&$calls, $answer, $error): IResponse {
				if (++$calls === 1) {
					throw $error;
				}

				return $answer;
			});

		self::assertSame(
			['count' => 1, 'next' => null, 'results' => [['id' => 7]]],
			$this->service($client)->searchDocuments('invoice', 1, 10),
		);
		self::assertSame(1, $this->history()['retried'] ?? null);
	}

	public function testARequestWithoutAnswerGetsASecondTry(): void {
		$answer = $this->response(200, '{"count":1,"next":null,"results":[{"id":7}]}');
		$calls = 0;
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(2))
			->method('get')
			->willReturnCallback(static function () use (&$calls, $answer): IResponse {
				if (++$calls === 1) {
					throw new RuntimeException('cURL error 28: Connection timed out after 3001 milliseconds for https://paperless.example.com/api/documents/?query=invoice');
				}

				return $answer;
			});

		self::assertSame(
			['count' => 1, 'next' => null, 'results' => [['id' => 7]]],
			$this->service($client)->searchDocuments('invoice', 1, 10),
		);
		self::assertSame(1, $this->history()['retried'] ?? null);
		self::assertSame(
			'cURL error 28: Connection timed out after 3001 milliseconds for https://paperless.example.com/api/documents/',
			$this->history()['events'][0]['message'] ?? null,
		);
	}

	public function testASecondRequestWithoutAnswerFails(): void {
		$calls = 0;
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(2))
			->method('get')
			->willReturnCallback(static function () use (&$calls): never {
				throw new RuntimeException(++$calls === 1 ? 'cURL error 6: Could not resolve host' : 'cURL error 7: Failed to connect');
			});

		try {
			$this->service($client)->searchDocuments('invoice', 1, 10);
			self::fail('The second request without answer did not fail.');
		} catch (RuntimeException $exception) {
			self::assertSame('cURL error 7: Failed to connect', $exception->getMessage());
		}
		// The search that fails records the failure, not the request.
		self::assertNull($this->history());
	}

	public function testAnAnswerOfPaperlessGetsNoSecondTry(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->willReturn($this->response(502, '<html>Bad gateway</html>'));

		$this->expectException(PaperlessRequestException::class);
		$this->expectExceptionMessage('Paperless returned HTTP 502.');

		$this->service($client)->searchDocuments('invoice', 1, 10);
	}

	/**
	 * A request that had a connection and then waited for Paperless in vain, as for a
	 * Paperless that hangs while it consumes documents, gets no second try: it would make
	 * the user wait twice as long and load the struggling Paperless twice (#128).
	 */
	public function testARequestThatFailsAfterTheTimeToConnectGetsNoSecondTry(): void {
		$this->readings = [self::NOW, self::NOW + 3.5];
		$error = new RuntimeException('cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received');
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('get')->willThrowException($error);

		try {
			$this->service($client)->searchDocuments('invoice', 1, 10);
			self::fail('The request that timed out did not fail the search.');
		} catch (RuntimeException $exception) {
			self::assertSame($error, $exception);
		}
		self::assertNull($this->history());
	}

	/**
	 * @return array<string, array{float}>
	 */
	public static function failuresWithinTheTimeToConnect(): array {
		return [
			'3498.7 milliseconds' => [3.4987],
			'3499.2 milliseconds' => [3.4992],
		];
	}

	/**
	 * A request that fails within the time to connect, and half a second to spare, never
	 * reached Paperless, and gets its second try (#128). Its duration counts to the
	 * nearest millisecond, as the history notes it.
	 */
	#[DataProvider('failuresWithinTheTimeToConnect')]
	public function testARequestThatFailsWithinTheTimeToConnectGetsASecondTry(float $seconds): void {
		$this->readings = [self::NOW, self::NOW + $seconds];
		$calls = 0;
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(2))
			->method('get')
			->willReturnCallback(function () use (&$calls): IResponse {
				if (++$calls === 1) {
					throw new RuntimeException('cURL error 28: Connection timed out after 3001 milliseconds for https://paperless.example.com/api/documents/?id__in=412');
				}

				return $this->response(200, self::NO_DOCUMENTS);
			});

		$this->service($client)->searchDocuments('invoice', 1, 10);

		self::assertSame(1, $this->history()['retried'] ?? null);
		self::assertSame(3499, $this->history()['events'][0]['durationMs'] ?? null);
	}

	/**
	 * The history keeps neither the token nor the term of a request that only its second
	 * try answered, in whatever case the error repeats them (#128).
	 */
	public function testARetryLeavesOutTheTokenAndTheTerm(): void {
		$calls = 0;
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function () use (&$calls): IResponse {
			if (++$calls === 1) {
				throw new RuntimeException('Token TEST_VALUE refused for Invoice at host');
			}

			return $this->response(200, self::NO_DOCUMENTS);
		});

		$this->service($client)->searchDocuments('invoice', 1, 10);

		self::assertSame('Token … refused for … at host', $this->history()['events'][0]['message'] ?? null);
	}

	/**
	 * The User-Agent names the version of the app, which Nextcloud is asked for once.
	 */
	public function testTheRequestsNameTheVersionOfTheApp(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->expects(self::once())
			->method('getAppVersion')
			->with(AppConstants::APP_ID)
			->willReturn('0.6.0');
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(2))
			->method('get')
			->with(self::anything(), self::callback(
				static fn (array $options): bool => $options['headers']['User-Agent'] === 'Nextcloud-Paperless-Unified-Search/0.6.0',
			))
			->willReturnCallback(fn (): IResponse => $this->response(200, self::NO_DOCUMENTS));

		$service = $this->service($client, appManager: $appManager);
		$service->searchDocuments('invoice', 1, 10);
		$service->searchDocuments('invoice', 2, 10);
	}

	/**
	 * Paperless 3 refuses a query of its advanced syntax that it can't parse, such as the
	 * range of dates that a user is still typing; its simple mode gets the plain words of
	 * the term and finds their documents. Neither answer is a problem of the search (#128).
	 */
	public function testAnUnfinishedQueryOfPaperless3GoesToItsSimpleMode(): void {
		$queries = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$queries): IResponse {
			$queries[] = $options['query'];

			return isset($options['query']['query'])
				? $this->response(400, self::INVALID_DATE, self::PAPERLESS_3)
				: $this->response(200, '{"count":1,"next":null,"results":[{"id":7}]}', self::PAPERLESS_3);
		});

		self::assertSame(
			['count' => 1, 'next' => null, 'results' => [['id' => 7]]],
			$this->service($client)->searchDocuments('invoice created:[2026 to', 2, 25),
		);
		self::assertSame([
			['query' => 'invoice created:[2026 to', 'page' => 2, 'page_size' => 25, 'fields' => self::FIELDS],
			['text' => 'invoice', 'page' => 2, 'page_size' => 25, 'fields' => self::FIELDS],
		], $queries);
		self::assertNull($this->history());
	}

	/**
	 * The filters of a search, such as the dates of Nextcloud's date filter, narrow the
	 * documents of the advanced syntax and of the simple mode alike.
	 */
	public function testTheFiltersNarrowTheDocumentsInEitherModeOfTheSearch(): void {
		$queries = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$queries): IResponse {
			$queries[] = $options['query'];

			return isset($options['query']['query'])
				? $this->response(400, self::INVALID_DATE, self::PAPERLESS_3)
				: $this->response(200, self::NO_DOCUMENTS, self::PAPERLESS_3);
		});
		$filters = [PaperlessApiService::CREATED_FROM => '2026-08-01', PaperlessApiService::CREATED_UNTIL => '2026-08-31'];

		$this->service($client)->searchDocuments('invoice created:[2026 to', 3, 25, $filters);

		self::assertSame([
			['query' => 'invoice created:[2026 to', 'page' => 3, 'page_size' => 25, 'fields' => self::FIELDS, 'created__date__gte' => '2026-08-01', 'created__date__lte' => '2026-08-31'],
			['text' => 'invoice', 'page' => 3, 'page_size' => 25, 'fields' => self::FIELDS, 'created__date__gte' => '2026-08-01', 'created__date__lte' => '2026-08-31'],
		], $queries);
	}

	/**
	 * A filter can neither replace the term nor the page, the size of a page or the fields,
	 * which keep the answer small.
	 */
	public function testAFilterReplacesNoParameterOfTheSearch(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/documents/', self::callback(static fn (array $options): bool => $options['query'] === [
				'query' => 'invoice',
				'page' => 2,
				'page_size' => 25,
				'fields' => self::FIELDS,
				'created__date__gte' => '2026-08-01',
			]))
			->willReturn($this->response(200, self::NO_DOCUMENTS));

		$this->service($client)->searchDocuments('invoice', 2, 25, [
			'query' => 'everything',
			'page' => '1',
			'page_size' => '50',
			'fields' => 'content',
			'created__date__gte' => '2026-08-01',
		]);
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function wordsOfQueries(): array {
		return [
			'a range still being typed' => ['invoice created:[2026 to', 'invoice'],
			'a finished range between words' => ['tax created:[2025 to 2026] receipt', 'tax receipt'],
			'a range in braces' => ['bill added:{2026-01-01 TO', 'bill'],
			'a field and its value' => ['tag:bills  insurance', 'insurance'],
			'a field and a quote still being typed' => ['contract title:"car', 'contract'],
			'operators, brackets and quotes' => ['(invoice OR "receipt") AND NOT draft', 'invoice receipt draft'],
			'words with umlauts' => ['Bürgschaft Rechnung created:[2026', 'Bürgschaft Rechnung'],
		];
	}

	/**
	 * The simple mode of Paperless 3 looks for every word that it gets, so a field that is
	 * still being typed, and every other part of the advanced syntax, would match no
	 * document: it gets only the plain words of the term.
	 */
	#[DataProvider('wordsOfQueries')]
	public function testTheSimpleModeGetsThePlainWordsOfTheTerm(string $term, string $words): void {
		$texts = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$texts): IResponse {
			if (isset($options['query']['query'])) {
				return $this->response(400, self::INVALID_DATE, self::PAPERLESS_3);
			}
			$texts[] = $options['query']['text'];

			return $this->response(200, self::NO_DOCUMENTS, self::PAPERLESS_3);
		});

		$this->service($client)->searchDocuments($term, 1, 5);

		self::assertSame([$words], $texts);
	}

	/**
	 * @return array<string, array{string, ?array<string, string>, bool}>
	 */
	public static function wordsInsideOthers(): array {
		return [
			'a word' => ['Zahnarzt', self::PAPERLESS_3, true],
			'several words' => [' Rechnung  Zahnarzt 2025 ', self::PAPERLESS_3, true],
			'a short word beside a longer one' => ['Rechnung Dr Sommer', self::PAPERLESS_3, true],
			'letters with a mark of their own' => ["Bu\u{308}rgschaft", self::PAPERLESS_3, true],
			'operators in small letters' => ['man not machine', self::PAPERLESS_3, true],
			'nothing' => [' ', self::PAPERLESS_3, false],
			'two letters' => ['Dr', self::PAPERLESS_3, false],
			'a word of three letters' => ['tax', self::PAPERLESS_3, true],
			'short words alone' => ['am 14', self::PAPERLESS_3, false],
			'two letters of two bytes each' => ['äö', self::PAPERLESS_3, false],
			'one letter beside a word' => ['Plan B', self::PAPERLESS_3, false],
			'a field' => ['Rechnung tag:unpaid', self::PAPERLESS_3, false],
			'a wildcard' => ['zahn*', self::PAPERLESS_3, false],
			'a phrase' => ['"Rechnung Zahnarzt"', self::PAPERLESS_3, false],
			'an operator' => ['invoice NOT draft', self::PAPERLESS_3, false],
			'the marker of a file' => ['[P412]', self::PAPERLESS_3, false],
			'a number with a mark in it' => ['E-2026-0812', self::PAPERLESS_3, false],
			'Paperless-ngx 2, which has no such search' => ['Zahnarzt', self::PAPERLESS_2, false],
			'before Paperless named its version' => ['Zahnarzt', null, false],
		];
	}

	/**
	 * Only plain words mean the same inside longer ones, and only Paperless 3 finds them there.
	 *
	 * @param ?array<string, string> $paperless
	 */
	#[DataProvider('wordsInsideOthers')]
	public function testOnlyPlainWordsAreLookedForInsideOthers(string $term, ?array $paperless, bool $searches): void {
		if ($paperless !== null) {
			$this->config
				->seed(AppConstants::APP_ID, 'paperless_version', $paperless['X-Version'])
				->seed(AppConstants::APP_ID, 'paperless_api_version', $paperless['X-Api-Version']);
		}

		self::assertSame($searches, $this->service($this->createStub(IClient::class))->searchesInsideWords($term));
	}

	/**
	 * The simple mode of Paperless 3 gets every word, with the page, the fields and the
	 * filters of the search, one try and three seconds.
	 */
	public function testTheWordsInsideOthersGoToTheSimpleMode(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/documents/', self::callback(static fn (array $options): bool => $options['timeout'] === 3 && $options['query'] === [
				'text' => 'Rechnung Zahnarzt',
				'page' => 2,
				'page_size' => 25,
				'fields' => 'id,title,created,correspondent,document_type,tags,owner,__search_hit__',
				PaperlessApiService::CREATED_FROM => '2026-08-01',
			]))
			->willReturn($this->response(200, '{"count":26,"next":null,"results":[{"id":7}]}', self::PAPERLESS_3));

		self::assertSame(
			['count' => 26, 'next' => null, 'results' => [['id' => 7]]],
			$this->service($client)->searchInsideWords(" Rechnung\tZahnarzt ", 2, 25, [PaperlessApiService::CREATED_FROM => '2026-08-01']),
		);
	}

	public function testARequestForTheWordsInsideOthersWithoutAnswerGetsNoSecondTry(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('get')->willThrowException(new RuntimeException('cURL error 7: Failed to connect'));

		try {
			$this->service($client)->searchInsideWords('Zahnarzt', 1, 25);
			self::fail('The request did not fail.');
		} catch (RuntimeException $error) {
			self::assertSame('cURL error 7: Failed to connect', $error->getMessage());
		}
		self::assertNull($this->history());
	}

	/**
	 * @return array<string, array{string, string, bool}>
	 */
	public static function textsWithTheWords(): array {
		return [
			'the word' => ['invoice', 'Electricity invoice', true],
			'in another case, inside a word' => ['ÄRZTE', 'Zahnärzte am Markt', true],
			'one of two words' => ['invoice dentist', 'Electricity invoice', false],
			'each in its place' => ['dentist invoice', 'Invoice 17 Dr. Summer, dentist', true],
			'a wildcard' => ['insur*', 'Insurance', true],
			'a word before a field' => ['dentist tag:unpaid', 'Invoice', false],
			'only a field' => ['tag:unpaid', 'Invoice', true],
			'only a mark' => ['?', 'Invoice', true],
			'nothing' => ['', 'Invoice', true],
		];
	}

	#[DataProvider('textsWithTheWords')]
	public function testSaysWhetherATextHoldsTheWordsOfATerm(string $term, string $text, bool $holds): void {
		self::assertSame($holds, PaperlessApiService::holdsTheWords($term, $text));
	}

	/**
	 * A term that is nothing but a field still being typed has no words for the simple
	 * mode, which would find nothing: the refusal of Paperless stands, which is no problem
	 * of the search either.
	 */
	public function testATermWithoutPlainWordsGoesToNoOtherMode(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->willReturn($this->response(400, self::INVALID_DATE, self::PAPERLESS_3));

		$rejection = $this->rejectedSearch($client, 'created:[2026 to');

		self::assertSame(400, $rejection->status);
		self::assertTrue($rejection->allowsSimpleSearch());
		self::assertNull($this->history());
	}

	/**
	 * Every request names a version of the API, so that a new default version of Paperless
	 * can't change the fields that the app reads: before Paperless named its version,
	 * version 9, which Paperless 2.16 and newer and Paperless 3 all accept; the contract
	 * tests in tests/e2e/paperless-contract.sh check it against real Paperless servers. The
	 * advanced query and its simple mode both, since the refusal of the first isn't the
	 * answer of a search whose version the app keeps.
	 */
	public function testBeforePaperlessNamedItsVersionEveryRequestAsksForVersion9OfTheApi(): void {
		$accepted = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$accepted): IResponse {
			$accepted[] = $options['headers']['Accept'];

			return isset($options['query']['query'])
				? $this->response(400, self::INVALID_DATE, self::PAPERLESS_3)
				: $this->response(200, self::NO_DOCUMENTS, self::PAPERLESS_3);
		});

		$this->service($client)->searchDocuments('invoice created:[2026 to', 1, 5);

		self::assertSame(['application/json; version=9', 'application/json; version=9'], $accepted);
	}

	/**
	 * The second try of a request of the simple mode leaves out the term as well.
	 */
	public function testARetryOfTheSimpleModeLeavesOutTheTerm(): void {
		$calls = 0;
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function () use (&$calls): IResponse {
			return match (++$calls) {
				1 => $this->response(400, self::INVALID_DATE, self::PAPERLESS_3),
				2 => throw new RuntimeException('cURL error 7: Failed to connect for invoice'),
				default => $this->response(200, self::NO_DOCUMENTS, self::PAPERLESS_3),
			};
		});

		$this->service($client)->searchDocuments('invoice created:[2026 to', 1, 25);

		self::assertSame('cURL error 7: Failed to connect for …', $this->history()['events'][0]['message'] ?? null);
	}

	/**
	 * @return array<string, array{array<string, string>}>
	 */
	public static function versionsWithoutSimpleSearch(): array {
		return [
			// Paperless 2 ignores the parameter text and would list all documents.
			'Paperless 2' => [self::PAPERLESS_2],
			'a Paperless that names no version' => [[]],
		];
	}

	/**
	 * @param array<string, string> $headers
	 */
	#[DataProvider('versionsWithoutSimpleSearch')]
	public function testOnlyPaperless3GetsTheTermInItsSimpleMode(array $headers): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->willReturn($this->response(400, self::INVALID_DATE, $headers));

		$rejection = $this->rejectedSearch($client, 'created:[2026 to');

		self::assertSame(400, $rejection->status);
		self::assertSame(RequestFailure::Http, $rejection->reason);
		self::assertSame('Paperless rejected the query with HTTP 400.', $rejection->getMessage());
	}

	/**
	 * @return array<string, array{int, int}>
	 */
	public static function termLengths(): array {
		return [
			'the longest term of Paperless' => [4096, 2],
			'a longer one, which its simple mode refuses as well' => [4097, 1],
		];
	}

	/**
	 * Paperless 3 searches at most 4096 characters in any mode; a longer term goes to no
	 * other mode, and the refusal of the simple mode is no problem either.
	 */
	#[DataProvider('termLengths')]
	public function testATermTooLongForPaperlessGoesToNoOtherMode(int $length, int $requests): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly($requests))
			->method('get')
			->willReturnCallback(fn (): IResponse => $this->response(400, '{"query":["The search query is too long (' . $length . ' characters). The maximum allowed length is 4096 characters."]}', self::PAPERLESS_3));

		// Characters, not bytes: ä takes two.
		self::assertSame(400, $this->rejectedSearch($client, str_repeat('ä', $length))->status);
	}

	/**
	 * Paperless refuses a page past the last one, as when documents go away between two
	 * pages of a search; the search finds nothing more (#128).
	 */
	public function testAPagePastTheLastOneIsRejected(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->willReturn($this->response(404, '{"detail":"Invalid page."}', self::PAPERLESS_3));

		$rejection = $this->rejectedSearch($client, 'invoice', 3);

		self::assertSame(404, $rejection->status);
		self::assertSame(RequestFailure::NotFound, $rejection->reason);
		self::assertFalse($rejection->allowsSimpleSearch());
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function similarTerms(): array {
		return [
			'the ID' => ['like:412', '412'],
			'the marker without its brackets' => ['like:P412', '412'],
			'the marker of a file' => ['like:[P412]', '412'],
			'capitals' => ['LIKE:[P412]', '412'],
			'small letters' => ['like:[p412]', '412'],
			'small letters without brackets' => ['Like:p412', '412'],
			'spaces around it' => ["  like:[P412]\n", '412'],
			'the smallest ID' => ['like:1', '1'],
			'a zero inside the ID' => ['like:[P102]', '102'],
			'an ID too large for an integer' => ['like:99999999999999999999', '99999999999999999999'],
		];
	}

	/**
	 * Paperless gets the ID in place of the term, which it would search for as words, with
	 * the page, the size and the fields of any search, and with its filters.
	 */
	#[DataProvider('similarTerms')]
	public function testALikeTermAsksPaperlessForSimilarDocuments(string $term, string $id): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/documents/', self::callback(static fn (array $options): bool => $options['query'] === [
				'more_like_id' => $id,
				'page' => 3,
				'page_size' => 25,
				'fields' => self::FIELDS,
				'created__date__gte' => '2026-08-01',
			]))
			->willReturn($this->response(200, '{"count":1,"next":null,"results":[{"id":7}]}', self::PAPERLESS_3));

		self::assertSame(
			['count' => 1, 'next' => null, 'results' => [['id' => 7]]],
			$this->service($client)->searchDocuments($term, 3, 25, ['created__date__gte' => '2026-08-01']),
		);
		self::assertSame('3.3.0', $this->config->getValueString(AppConstants::APP_ID, 'paperless_version'));
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function otherTermsWithLike(): array {
		return [
			'no ID' => ['like:'],
			'a word' => ['like:abc'],
			'a marker with a word' => ['like:[Pabc]'],
			'a leading zero' => ['like:012'],
			'a marker with a leading zero' => ['like:[P012]'],
			'zero' => ['like:0'],
			'a negative ID' => ['like:-412'],
			'brackets without the P' => ['like:[412]'],
			'a marker that is still being typed' => ['like:[P412'],
			'a marker without its opening bracket' => ['like:P412]'],
			'another letter' => ['like:Q412'],
			'a further word' => ['like:412 invoice'],
			'a word in front' => ['invoice like:412'],
			'a space after the colon' => ['like: 412'],
			'another line' => ["like:412\ninvoice"],
			'a longer field' => ['unlike:412'],
			'the word alone' => ['like'],
			'digits of another script' => ['like:٤١٢'],
		];
	}

	/**
	 * Every other term with like: is a search as any other, whatever Paperless makes of it.
	 */
	#[DataProvider('otherTermsWithLike')]
	public function testAnyOtherTermWithLikeIsAnOrdinarySearch(string $term): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/documents/', self::callback(static fn (array $options): bool => $options['query'] === [
				'query' => $term,
				'page' => 1,
				'page_size' => 25,
				'fields' => self::FIELDS,
			]))
			->willReturn($this->response(200, self::NO_DOCUMENTS, self::PAPERLESS_3));

		$this->service($client)->searchDocuments($term, 1, 25);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function refusalsOfADocument(): array {
		return [
			'a document that Paperless does not have' => ['Invalid more_like_id'],
			'a document that the account may not view' => ['Insufficient permissions.'],
		];
	}

	/**
	 * Paperless refuses an ID as these words alone: that comes from what the user typed, so
	 * it finds nothing, and the simple mode, which has no such question, isn't asked.
	 */
	#[DataProvider('refusalsOfADocument')]
	public function testARefusedDocumentRejectsTheSearch(string $body): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->willReturn($this->response(403, $body, self::PAPERLESS_3));

		$rejection = $this->rejectedSearch($client, 'like:[P412]');

		self::assertSame(403, $rejection->status);
		self::assertTrue($rejection->refusesTheDocument());
		self::assertFalse($rejection->allowsSimpleSearch());
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function versionsThatDoNotCheckTheDocument(): array {
		return [
			'the oldest supported' => ['2.16.0'],
			'the last before the check' => ['2.20.12'],
		];
	}

	/**
	 * Before Paperless-ngx 2.20.13, Paperless answers an ID that it doesn't have with the
	 * error of any search that failed, and only that error tells it: the search finds
	 * nothing, and the simple mode isn't asked.
	 */
	#[DataProvider('versionsThatDoNotCheckTheDocument')]
	public function testAnOlderPaperlessRefusesAnUnknownDocumentWithItsError(string $version): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->willReturn($this->response(400, self::SEARCH_ERROR, ['X-Version' => $version, 'X-Api-Version' => '9']));

		$rejection = $this->rejectedSearch($client, 'like:999');

		self::assertSame(400, $rejection->status);
		self::assertTrue($rejection->refusesTheDocument());
		self::assertFalse($rejection->allowsSimpleSearch());
	}

	/**
	 * @return array<string, array{string, array<string, string>}>
	 */
	public static function errorsThatRefuseNoDocument(): array {
		return [
			'a Paperless that checks the document' => ['like:412', ['X-Version' => '2.20.13', 'X-Api-Version' => '9']],
			'the last release of 2.20' => ['like:412', ['X-Version' => '2.20.15', 'X-Api-Version' => '9']],
			'an answer without a version' => ['like:412', []],
			'another term on an older Paperless' => ['invoice', ['X-Version' => '2.20.12', 'X-Api-Version' => '9']],
		];
	}

	/**
	 * @param array<string, string> $headers
	 */
	#[DataProvider('errorsThatRefuseNoDocument')]
	public function testTheErrorOfAPaperlessStillFailsOtherwise(string $term, array $headers): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(400, self::SEARCH_ERROR, $headers));

		try {
			$this->service($client)->searchDocuments($term, 1, 25);
			self::fail('The answer did not fail the search.');
		} catch (PaperlessRequestException $exception) {
			self::assertSame(PaperlessRequestException::class, $exception::class);
			self::assertSame(400, $exception->status);
		}
	}

	/**
	 * An older Paperless refuses an unknown document with HTTP 400 and the words of its
	 * error together: either of them alone still fails the search.
	 *
	 * @return array<string, array{int, string}>
	 */
	public static function failuresOfAnOlderPaperless(): array {
		return [
			'its words with another status' => [500, self::SEARCH_ERROR],
			'other words with HTTP 400' => [400, '{"detail":"Bad request."}'],
		];
	}

	#[DataProvider('failuresOfAnOlderPaperless')]
	public function testOnlyTheErrorOfAnOlderPaperlessRefusesTheDocument(int $status, string $body): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response($status, $body, ['X-Version' => '2.20.12', 'X-Api-Version' => '9']));

		try {
			$this->service($client)->searchDocuments('like:412', 1, 25);
			self::fail('The answer did not fail the search.');
		} catch (PaperlessRequestException $exception) {
			self::assertSame(PaperlessRequestException::class, $exception::class);
			self::assertSame($status, $exception->status);
		}
	}

	public function testAPagePastTheLastOfSimilarDocumentsIsRejected(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->willReturn($this->response(404, '{"detail":"Invalid page."}', self::PAPERLESS_3));

		$rejection = $this->rejectedSearch($client, 'like:412', 3);

		self::assertSame(404, $rejection->status);
		self::assertFalse($rejection->refusesTheDocument());
	}

	public function testAQueryThatPaperlessCanNotReadIsNoRefusedDocument(): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(400, self::INVALID_DATE, ['X-Version' => '2.20.13', 'X-Api-Version' => '9']));

		self::assertFalse($this->rejectedSearch($client, 'created:[2026 to')->refusesTheDocument());
	}

	/**
	 * @return array<string, array{string, int, ?string}>
	 */
	public static function failuresOfSimilarDocuments(): array {
		return [
			'an account that may view no documents' => ['like:412', 403, '{"detail":"You do not have permission to perform this action."}'],
			'the page of a proxy' => ['like:412', 403, '<html><title>403 Forbidden</title></html>'],
			'no body' => ['like:412', 403, null],
			'the words with another status' => ['like:412', 500, 'Invalid more_like_id'],
			'the words for a search of another term' => ['invoice', 403, 'Invalid more_like_id'],
			'the first page not found, at a wrong URL' => ['like:412', 404, '{"detail":"Not found."}'],
			'an index that Paperless can not read' => ['like:412', 400, self::SEARCH_ERROR],
		];
	}

	/**
	 * Whatever else Paperless or a proxy answers still fails the search, and the history
	 * shows it, as an account that lost its permissions has to be noticed.
	 */
	#[DataProvider('failuresOfSimilarDocuments')]
	public function testOtherAnswersStillFailASearchForSimilarDocuments(string $term, int $status, ?string $body): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response($status, $body, self::PAPERLESS_3));

		try {
			$this->service($client)->searchDocuments($term, 1, 25);
			self::fail('The answer did not fail the search.');
		} catch (PaperlessRequestException $exception) {
			self::assertSame(PaperlessRequestException::class, $exception::class);
			self::assertSame($status, $exception->status);
		}
	}

	/**
	 * @return array<string, array{int, int, ?string}>
	 */
	public static function failuresOfASearch(): array {
		return [
			'a first page that is not found, at a wrong URL' => [404, 1, '{"detail":"Not found."}'],
			'HTTP 400 of a proxy' => [400, 1, '<html><title>400 The plain HTTP request was sent to HTTPS port</title></html>'],
			'HTTP 400 for another parameter' => [400, 1, '{"detail":"Specify only one of text, title_search, query, or more_like_id."}'],
			'HTTP 400 with a list' => [400, 1, '["query"]'],
			'HTTP 400 without a body' => [400, 1, null],
			'a refused token' => [401, 2, '{"detail":"Invalid token."}'],
			'a server error' => [500, 2, ''],
		];
	}

	/**
	 * Every other answer that isn't 2xx still fails the search, and the history shows it,
	 * also HTTP 400 and 404 that don't refuse what the user typed (#128).
	 */
	#[DataProvider('failuresOfASearch')]
	public function testOtherAnswersStillFailTheSearch(int $status, int $page, ?string $body): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->willReturn($this->response($status, $body, self::PAPERLESS_3));

		try {
			$this->service($client)->searchDocuments('invoice', $page, 25);
			self::fail('The answer did not fail the search.');
		} catch (PaperlessRequestException $exception) {
			self::assertSame(PaperlessRequestException::class, $exception::class);
			self::assertSame($status, $exception->status);
		}
	}

	/**
	 * Every request of the app to the documents of Paperless: the test of the connection,
	 * a search, a search for similar documents, and the newest documents of the widget.
	 *
	 * @return array<string, array{callable(PaperlessApiService): mixed}>
	 */
	public static function requestsForDocuments(): array {
		return [
			'the test of the connection' => [static fn (PaperlessApiService $service): mixed => $service->probe('http://paperless:8000', 'TEST_VALUE', true)],
			'a search' => [static fn (PaperlessApiService $service): mixed => $service->searchDocuments('invoice', 1, 25)],
			'a search of the advanced syntax' => [static fn (PaperlessApiService $service): mixed => $service->searchDocuments('created:[2026 to 2027]', 1, 25)],
			'a search for similar documents' => [static fn (PaperlessApiService $service): mixed => $service->searchDocuments('like:412', 1, 25)],
			'the newest documents' => [static fn (PaperlessApiService $service): mixed => $service->findRecentDocuments(5)],
			'a list of names' => [static fn (PaperlessApiService $service): mixed => $service->findTags()],
		];
	}

	/**
	 * Paperless-ngx 3.5 answers only the host of PAPERLESS_URL and localhost once
	 * PAPERLESS_URL is set, and refuses any other host name, such as the one of its Docker
	 * service, with the plain page of Django, before any of its own code runs: without the
	 * header X-Version. It read as an error of Paperless to try again later; now it has a
	 * cause of its own, whose message says what to change, and neither the cause nor its
	 * message name the host (#491).
	 *
	 * @param callable(PaperlessApiService): mixed $request
	 */
	#[DataProvider('requestsForDocuments')]
	public function testAHostNameThatPaperlessRefusesHasACauseOfItsOwn(callable $request): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('get')->willReturn($this->response(400, self::DISALLOWED_HOST));

		try {
			$request($this->service($client, 'http://paperless:8000'));
			self::fail('The answer did not fail the request.');
		} catch (PaperlessRequestException $exception) {
			self::assertSame(PaperlessRequestException::class, $exception::class);
			self::assertSame([RequestFailure::DisallowedHost, 400], [$exception->reason, $exception->status]);
			self::assertSame('Paperless refused the host name of the request with HTTP 400.', $exception->getMessage());
		}
	}

	/**
	 * Only the plain page of Django without the version of Paperless is a refused host
	 * name: any other answer of HTTP 400, also the page of a proxy and a page of Django
	 * that Paperless sent with its version, and that page with another status keep the
	 * cause that they had (#491).
	 *
	 * @return array<string, array{int, ?string, array<string, string>, RequestFailure}>
	 */
	public static function answersLikeARefusedHost(): array {
		return [
			'the page of a proxy' => [400, '<html><head><title>400 Bad Request</title></head><body><center><h1>400 Bad Request</h1></center><hr><center>nginx</center></body></html>', [], RequestFailure::Http],
			'the page of Django from Paperless with its version' => [400, self::DISALLOWED_HOST, self::PAPERLESS_3, RequestFailure::Http],
			'JSON without a version' => [400, '{"detail":"Bad request."}', [], RequestFailure::Http],
			'no body' => [400, null, [], RequestFailure::Http],
			'the page with another status' => [403, self::DISALLOWED_HOST, [], RequestFailure::Unauthorized],
			'the page of a server error' => [500, self::DISALLOWED_HOST, [], RequestFailure::Http],
		];
	}

	/**
	 * @param array<string, string> $headers
	 */
	#[DataProvider('answersLikeARefusedHost')]
	public function testOnlyThePageOfDjangoWithoutAVersionIsARefusedHost(int $status, ?string $body, array $headers, RequestFailure $reason): void {
		foreach (self::requestsForDocuments() as $name => [$request]) {
			$client = $this->createStub(IClient::class);
			$client->method('get')->willReturnCallback(fn (): IResponse => $this->response($status, $body, $headers));

			try {
				$request($this->service($client));
				self::fail('The answer did not fail ' . $name . '.');
			} catch (PaperlessRequestException $exception) {
				self::assertSame(PaperlessRequestException::class, $exception::class, $name);
				self::assertSame([$reason, $status], [$exception->reason, $exception->status], $name);
			}
		}
	}

	/**
	 * The test of the connection returns the version that Paperless names, which saving
	 * stores for the settings.
	 */
	public function testTheConnectionTestReturnsTheVersionOfPaperless(): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(200, self::NO_DOCUMENTS, self::PAPERLESS_3));

		$version = $this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false)->version;

		self::assertNotNull($version);
		self::assertSame('3.3.0', $version->version);
		self::assertSame('10', $version->apiVersion);
	}

	public function testAConnectionTestWithoutAVersionReturnsNone(): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(200, self::NO_DOCUMENTS));

		self::assertNull($this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false)->version);
	}

	/**
	 * @return array<string, array{string, int, ?list<int>}>
	 */
	public static function probes(): array {
		return [
			'the IDs of all documents' => ['{"count":3,"next":null,"all":[3,2,1],"results":[{"id":3}]}', 3, [3, 2, 1]],
			'no documents' => ['{"count":0,"next":null,"all":[],"results":[]}', 0, []],
			'no field all' => ['{"count":1180,"next":null,"results":[{"id":3}]}', 1180, null],
			'no list in all' => ['{"count":3,"all":"3,2,1","results":[{"id":3}]}', 3, null],
			'an ID that is no number' => ['{"count":2,"all":[2,"1"],"results":[{"id":2}]}', 2, null],
			'no count' => ['{"results":[{"id":3}]}', 1, null],
		];
	}

	/**
	 * The test of the connection also says how many documents the account of the token may
	 * view, and which, when Paperless lists their IDs in the field all, as Paperless-ngx
	 * does for the selection of all documents.
	 *
	 * @param ?list<int> $documentIds
	 */
	#[DataProvider('probes')]
	public function testTheProbeCountsTheDocumentsOfPaperless(string $body, int $documents, ?array $documentIds): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(200, $body, self::PAPERLESS_3));

		$status = $this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false);

		self::assertSame('3.3.0', $status->version?->version);
		self::assertSame($documents, $status->documents);
		self::assertSame($documentIds, $status->documentIds);
	}

	/**
	 * occ tests the stored settings, and the overview of the administration settings then
	 * shows the version of the answer and the warnings about the account of the token.
	 */
	public function testProbingTheSettingsUsesThemAndRemembersTheVersionAndTheWarnings(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(2))
			->method('get')
			->with(
				self::stringStartsWith('http://paperless:8000/api/'),
				self::callback(static fn (array $options): bool => $options['headers']['Authorization'] === 'Token TEST_VALUE'
					&& $options['nextcloud'] === ['allow_local_address' => true]),
			)
			->willReturnCallback(fn (string $url, array $options): IResponse => $url === 'http://paperless:8000/api/documents/'
				&& $options['query'] === ['page' => 1, 'page_size' => 1, 'fields' => 'id']
				? $this->response(200, self::NO_DOCUMENTS, self::PAPERLESS_3)
				: $this->response(200, self::SUPERUSER, self::PAPERLESS_3));

		$status = $this->service($client, 'http://paperless:8000', 'TEST_VALUE', true)->probeTheSettings();

		self::assertSame(0, $status->documents);
		self::assertSame([TokenWarning::Superuser], $status->tokenWarnings);
		self::assertSame([...self::VERSION_KEYS, AppConstants::APP_ID . '.token_warnings'], $this->config->calls('setValueString'));
		self::assertSame('3.3.0', $this->config->stored(AppConstants::APP_ID, 'paperless_version'));
		self::assertSame('superuser', $this->config->stored(AppConstants::APP_ID, 'token_warnings'));
	}

	/**
	 * A test of the stored settings after which Paperless doesn't say what the account of
	 * the token may do, as when the question gets no answer in time or not one of JSON,
	 * keeps the warnings that an earlier test found, and one that finds none forgets them.
	 *
	 * @return array<string, array{?int, ?string}>
	 */
	public static function passingFailures(): array {
		return [
			'no answer in time' => [null, null],
			'an error of the server' => [500, '<html>Internal Server Error</html>'],
			'a page of HTML' => [200, '<!doctype html><title>Sign in</title>'],
		];
	}

	#[DataProvider('passingFailures')]
	public function testProbingTheSettingsKeepsTheWarningsWhenPaperlessDoesNotAnswer(?int $status, ?string $body): void {
		$answered = false;
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url) use (&$answered, $status, $body): IResponse {
			if (str_ends_with($url, '/api/documents/')) {
				return $this->response(200, self::NO_DOCUMENTS);
			}
			if ($answered) {
				return $this->response(200, self::VIEWER);
			}
			if ($status === null) {
				throw new RuntimeException('cURL error 28: Operation timed out after 3000 milliseconds');
			}

			return $this->response($status, $body);
		});
		$this->config->seed(AppConstants::APP_ID, 'token_warnings', 'staff', true);
		$service = $this->service($client);

		$probed = $service->probeTheSettings();
		self::assertNull($probed->tokenWarnings);
		self::assertFalse($probed->privilegesRefused);
		self::assertSame('staff', $this->config->stored(AppConstants::APP_ID, 'token_warnings'));

		$answered = true;
		self::assertSame([], $service->probeTheSettings()->tokenWarnings);
		self::assertNull($this->config->stored(AppConstants::APP_ID, 'token_warnings'));
	}

	/**
	 * A test after which Paperless refuses to say what the account may do forgets the
	 * warnings of an earlier one: the account may no longer view its UI settings, so it is
	 * no longer the superuser that they warn about, and they belong to an account that has
	 * changed since.
	 *
	 * @return array<string, array{int}>
	 */
	public static function refusals(): array {
		return [
			'HTTP 403' => [403],
		];
	}

	#[DataProvider('refusals')]
	public function testProbingTheSettingsForgetsTheWarningsWhenPaperlessRefusesToSay(int $status): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(fn (string $url): IResponse => str_ends_with($url, '/api/documents/')
			? $this->response(200, self::NO_DOCUMENTS)
			: $this->response($status, '{"detail":"You do not have permission to perform this action."}'));
		$this->config->seed(AppConstants::APP_ID, 'token_warnings', 'superuser', true);

		$probed = $this->service($client)->probeTheSettings();

		self::assertNull($probed->tokenWarnings);
		self::assertTrue($probed->privilegesRefused);
		self::assertNull($this->config->stored(AppConstants::APP_ID, 'token_warnings'));
	}

	/**
	 * @return array<string, array{int, ?string, ?list<TokenWarning>, bool}>
	 */
	public static function privileges(): array {
		return [
			'an account that may only view' => [200, self::VIEWER, [], false],
			'a superuser' => [200, self::SUPERUSER, [TokenWarning::Superuser], false],
			// Paperless answers it only to an account that may view its UI settings.
			'an account that may not view its UI settings' => [403, '{"detail":"You do not have permission to perform this action."}', null, true],
			// A proxy that doesn't pass the page on says nothing of the account.
			'a proxy that hides the list' => [404, '{"detail":"Not found."}', null, false],
			'a refusal with the answer of a superuser' => [500, self::SUPERUSER, null, false],
			'another answer of success' => [204, self::SUPERUSER, null, false],
			'a page of HTML' => [200, '<!doctype html><title>Sign in</title>', null, false],
			'an answer without the permissions' => [200, '{"user":{"is_superuser":true}}', null, false],
			'no answer at all' => [200, null, null, false],
			'a token that Paperless no longer takes' => [401, '{"detail":"Invalid token."}', null, false],
		];
	}

	/**
	 * After Paperless has answered the test of the connection, the test asks what the
	 * account of the token may do; whatever answer doesn't say leaves it unknown, only HTTP
	 * 403 is a refusal to say, and the test passes either way.
	 *
	 * @param ?list<TokenWarning> $warnings
	 */
	#[DataProvider('privileges')]
	public function testTheProbeNamesWhatTheAccountOfTheTokenMayDo(int $status, ?string $body, ?array $warnings, bool $refused): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(fn (string $url): IResponse => str_ends_with($url, '/api/documents/')
			? $this->response(200, self::NO_DOCUMENTS, self::PAPERLESS_3)
			: $this->response($status, $body, self::PAPERLESS_3));

		$probed = $this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false);

		self::assertSame('3.3.0', $probed->version?->version);
		self::assertSame($warnings, $probed->tokenWarnings);
		self::assertSame($refused, $probed->privilegesRefused);
	}

	/**
	 * @return array<string, array{array{int, ?string}, array{int, ?string}, array{int, ?string}, list<TokenWarning>}>
	 */
	public static function namesOfOthers(): array {
		$newest = [200, self::NEWEST];
		$refused = [403, '{"detail":"You do not have permission to perform this action."}'];
		$correspondents = [200, '{"count":2,"next":null,"results":[{"id":7,"name":"Seven"},{"id":8,"name":"Eight"}]}'];
		$types = [200, self::NEWEST_TYPE];
		$none = [200, self::NO_DOCUMENTS];

		return [
			'every name' => [$newest, $correspondents, $types, []],
			'a correspondent of another owner' => [$newest, [200, '{"count":1,"next":null,"results":[{"id":7,"name":"Seven"}]}'], $types, [TokenWarning::HidesNamesOfOthers]],
			'every correspondent of another owner' => [$newest, $none, $types, [TokenWarning::HidesNamesOfOthers]],
			'a type of another owner' => [$newest, $correspondents, $none, [TokenWarning::HidesNamesOfOthers]],
			// A list that fails says nothing, and the other can still tell.
			'correspondents that fail, and a type of another owner' => [$newest, $refused, $none, [TokenWarning::HidesNamesOfOthers]],
			'correspondents that fail, and every type' => [$newest, $refused, $types, []],
			'correspondents that are no JSON, and every type' => [$newest, [200, '<!doctype html>'], $types, []],
			'correspondents without a list, and every type' => [$newest, [200, '{"detail":"Not a list."}'], $types, []],
			'newest documents that Paperless refuses' => [$refused, $none, $none, []],
			'newest documents that are no JSON' => [[200, '<!doctype html>'], $none, $none, []],
		];
	}

	/**
	 * The permission to view correspondents and types says nothing about one that another
	 * user owns (#229): Paperless names it on the document and leaves it out of the list,
	 * so the test of the connection compares the two for the newest documents. Whatever
	 * doesn't answer finds nothing, and the test passes either way.
	 *
	 * @param array{int, ?string} $newest
	 * @param array{int, ?string} $correspondents
	 * @param array{int, ?string} $types
	 * @param list<TokenWarning> $warnings
	 */
	#[DataProvider('namesOfOthers')]
	public function testTheProbeWarnsAboutNamesThatTheAccountCanNotSee(array $newest, array $correspondents, array $types, array $warnings): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(fn (string $url, array $options): IResponse => match (true) {
			str_ends_with($url, '/api/ui_settings/') => $this->response(200, self::VIEWER),
			str_ends_with($url, '/api/correspondents/') => $this->response(...$correspondents),
			str_ends_with($url, '/api/document_types/') => $this->response(...$types),
			$options['query']['fields'] === 'id' => $this->response(200, self::FIRST_DOCUMENT),
			default => $this->response(...$newest),
		});

		self::assertSame($warnings, $this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false)->tokenWarnings);
	}

	/**
	 * @return array<string, array{string, list<TokenWarning>}>
	 */
	public static function tagsOfOthers(): array {
		return [
			'every tag, also that of the inbox, whose name no result shows' => ['{"count":2,"next":null,"results":[{"id":1,"name":"Inbox","is_inbox_tag":true},{"id":2,"name":"Two","is_inbox_tag":false}]}', []],
			'a tag of another owner' => ['{"count":1,"next":null,"results":[{"id":1,"name":"Inbox","is_inbox_tag":true}]}', [TokenWarning::HidesNamesOfOthers]],
			'the tag of the inbox of another owner' => ['{"count":1,"next":null,"results":[{"id":2,"name":"Two","is_inbox_tag":false}]}', [TokenWarning::HidesNamesOfOthers]],
		];
	}

	/**
	 * A tag of another owner hides its name as a correspondent does. The search leaves out
	 * the name of the tag of the inbox on purpose, which doesn't make it one that the
	 * account can't see.
	 *
	 * @param list<TokenWarning> $warnings
	 */
	#[DataProvider('tagsOfOthers')]
	public function testTheProbeWarnsAboutTagsThatTheAccountCanNotSee(string $tags, array $warnings): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(fn (string $url, array $options): IResponse => match (true) {
			str_ends_with($url, '/api/ui_settings/') => $this->response(200, self::VIEWER),
			str_ends_with($url, '/api/tags/') => $this->response(200, $tags),
			$options['query']['fields'] === 'id' => $this->response(200, self::FIRST_DOCUMENT),
			default => $this->response(200, '{"count":1,"next":null,"results":[{"id":3,"correspondent":null,"document_type":null,"tags":[1,2]}]}'),
		});

		self::assertSame($warnings, $this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false)->tokenWarnings);
	}

	/**
	 * An account that may not view correspondents at all keeps that warning, and one about
	 * a type that another user owns comes after it.
	 */
	public function testTheWarningAboutTheNamesOfOthersComesAfterTheOthers(): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(fn (string $url, array $options): IResponse => match (true) {
			str_ends_with($url, '/api/ui_settings/') => $this->response(200, '{"user":{"is_staff":false,"is_superuser":false},"permissions":["view_document","view_documenttype","view_tag","view_note","view_user","view_customfield","view_uisettings"]}'),
			str_ends_with($url, '/api/correspondents/') => $this->response(403, '{"detail":"You do not have permission to perform this action."}'),
			str_ends_with($url, '/api/document_types/') => $this->response(200, self::NO_DOCUMENTS),
			$options['query']['fields'] === 'id' => $this->response(200, self::FIRST_DOCUMENT),
			default => $this->response(200, self::NEWEST),
		});

		$probed = $this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false);

		self::assertSame([TokenWarning::HidesCorrespondents, TokenWarning::HidesNamesOfOthers], $probed->tokenWarnings);
		// Paperless said what the account may do.
		self::assertFalse($probed->privilegesRefused);
	}

	/**
	 * The test of the connection asks for the newest documents with only the fields that it
	 * needs, then for each list with each ID once, each with the short time of a question
	 * that only adds to the test, and allows the local network as the form says.
	 */
	public function testTheQuestionForTheNamesAsksWhatItNeeds(): void {
		$requests = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$requests): IResponse {
			$requests[] = [$url, $options['query'], $options['timeout'], $options['nextcloud']];

			return $this->response(200, match (true) {
				str_ends_with($url, '/api/ui_settings/') => self::VIEWER,
				str_ends_with($url, '/api/correspondents/') => '{"count":2,"next":null,"results":[{"id":7,"name":"Seven"},{"id":8,"name":"Eight"}]}',
				str_ends_with($url, '/api/document_types/') => self::NEWEST_TYPE,
				$options['query']['fields'] === 'id' => self::FIRST_DOCUMENT,
				default => self::NEWEST,
			});
		});

		$this->service($client)->probe('http://paperless:8000/', 'TEST_VALUE', true);

		$local = ['allow_local_address' => true];
		self::assertSame([
			['http://paperless:8000/api/documents/', ['page' => 1, 'page_size' => 1, 'fields' => 'id'], 10, $local],
			['http://paperless:8000/api/ui_settings/', [], 3, $local],
			['http://paperless:8000/api/documents/', ['ordering' => '-added', 'page' => 1, 'page_size' => 25, 'fields' => 'id,correspondent,document_type,tags'], 3, $local],
			['http://paperless:8000/api/correspondents/', ['id__in' => '7,8', 'page_size' => 2], 3, $local],
			['http://paperless:8000/api/document_types/', ['id__in' => '2', 'page_size' => 1], 3, $local],
		], $requests);
	}

	/**
	 * A superuser sees every name, and documents that name no correspondent and no type
	 * have no name to miss: neither costs a request for a list.
	 *
	 * @param list<string> $paths
	 */
	#[DataProvider('answersWithoutNames')]
	public function testTheProbeAsksForNoNamesThatCanNotBeMissing(string $account, string $newest, array $paths): void {
		$asked = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use ($account, $newest, &$asked): IResponse {
			$asked[] = substr($url, strlen('https://paperless.example.com'));

			return $this->response(200, match (true) {
				str_ends_with($url, '/api/ui_settings/') => $account,
				$options['query']['fields'] === 'id' => self::FIRST_DOCUMENT,
				default => $newest,
			});
		});

		$this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false);

		self::assertSame($paths, $asked);
	}

	/**
	 * @return array<string, array{string, string, list<string>}>
	 */
	public static function answersWithoutNames(): array {
		return [
			'a superuser' => [self::SUPERUSER, self::NEWEST, ['/api/documents/', '/api/ui_settings/']],
			'documents without a name' => [self::VIEWER, '{"count":1,"next":null,"results":[{"id":3,"correspondent":null,"document_type":null},"no document"]}', ['/api/documents/', '/api/ui_settings/', '/api/documents/']],
		];
	}

	/**
	 * A question for the names without answer, such as one that times out, gets no second
	 * try, finds nothing, and the test of the connection passes.
	 */
	#[DataProvider('pathsWithoutAnswer')]
	public function testAQuestionForTheNamesWithoutAnswerFindsNothing(string $path, int $requests): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly($requests))->method('get')->willReturnCallback(function (string $url, array $options) use ($path): IResponse {
			if (str_ends_with($url, '/api/ui_settings/')) {
				return $this->response(200, self::VIEWER);
			}
			if (($options['query']['fields'] ?? '') === 'id') {
				return $this->response(200, self::FIRST_DOCUMENT);
			}
			if (str_ends_with($url, $path)) {
				throw new RuntimeException('cURL error 28: Operation timed out after 3001 milliseconds');
			}

			return $this->response(200, str_ends_with($url, '/api/document_types/') ? self::NEWEST_TYPE : self::NEWEST);
		});

		self::assertSame([], $this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false)->tokenWarnings);
	}

	/**
	 * The path that gets no answer, and how many requests the test of the connection sends.
	 *
	 * @return array<string, array{string, int}>
	 */
	public static function pathsWithoutAnswer(): array {
		return [
			'the newest documents' => ['/api/documents/', 3],
			'the correspondents' => ['/api/correspondents/', 5],
		];
	}

	/**
	 * A request for the privileges that gets no answer, such as one that times out, gets no
	 * second try and leaves them unknown, and the test of the connection still passes.
	 */
	public function testAQuestionForThePrivilegesWithoutAnswerLeavesThemUnknown(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(2))->method('get')->willReturnCallback(function (string $url): IResponse {
			if (str_ends_with($url, '/api/ui_settings/')) {
				throw new RuntimeException('cURL error 28: Operation timed out after 3001 milliseconds');
			}

			return $this->response(200, self::NO_DOCUMENTS);
		});

		self::assertNull($this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false)->tokenWarnings);
	}

	/**
	 * A body that the client of Nextcloud hands over as a stream, which it doesn't for
	 * these requests, says nothing either.
	 */
	public function testAnAnswerWithoutATextLeavesThePrivilegesUnknown(): void {
		$stream = fopen('php://memory', 'rb');
		$privileges = $this->createStub(IResponse::class);
		$privileges->method('getStatusCode')->willReturn(200);
		$privileges->method('getBody')->willReturn($stream);
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(fn (string $url): IResponse => str_ends_with($url, '/api/documents/')
			? $this->response(200, self::NO_DOCUMENTS)
			: $privileges);

		self::assertNull($this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false)->tokenWarnings);
	}

	/**
	 * A test of the connection that fails asks nothing more.
	 */
	public function testAFailedTestOfTheConnectionAsksForNoPrivileges(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('get')->willReturn($this->response(401, '{"detail":"Invalid token."}'));

		self::assertSame(RequestFailure::Unauthorized, $this->failedConnectionTest($client)->reason);
	}

	/**
	 * A search stores the version of Paperless only when it changes, so that searches that
	 * work write nothing; an answer without a version keeps the stored one.
	 */
	public function testASearchRemembersTheVersionOfPaperlessWhenItChanges(): void {
		$headers = self::PAPERLESS_2;
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function () use (&$headers): IResponse {
			return $this->response(200, self::NO_DOCUMENTS, $headers);
		});
		$service = $this->service($client);

		$service->searchDocuments('invoice', 1, 10);
		$service->searchDocuments('invoice', 1, 10);
		self::assertSame(self::VERSION_KEYS, $this->config->calls('setValueString'));
		self::assertSame('2.20.13', $this->config->stored(AppConstants::APP_ID, 'paperless_version'));

		$headers = self::PAPERLESS_3;
		$service->searchDocuments('invoice', 1, 10);
		$headers = [];
		$service->searchDocuments('invoice', 1, 10);

		self::assertSame([...self::VERSION_KEYS, ...self::VERSION_KEYS], $this->config->calls('setValueString'));
		self::assertSame('3.3.0', $this->config->stored(AppConstants::APP_ID, 'paperless_version'));
		self::assertSame('10', $this->config->stored(AppConstants::APP_ID, 'paperless_api_version'));
	}

	/**
	 * The names of correspondents and types come in one request for all IDs, as
	 * Paperless-ngx 3.3.0 answered it (tests/Unit/fixtures/README.md), with every field of
	 * each object and without the ID that it doesn't have.
	 */
	public function testTheNamesOfAListComeInOneRequest(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/correspondents/', self::callback(
				static fn (array $options): bool => $options['query'] === ['id__in' => '1,2,99', 'page_size' => 3]
					&& $options['headers'] === [
						'Authorization' => 'Token TEST_VALUE',
						'Accept' => 'application/json; version=9',
						'User-Agent' => 'Nextcloud-Paperless-Unified-Search/0.5.1',
					]
					&& $options['connect_timeout'] === 3
					&& $options['timeout'] === 3
					&& $options['http_errors'] === false,
			))
			->willReturn($this->response(200, self::fixture('paperless-3.3.0-correspondents.json')));

		self::assertSame(
			[1 => 'ACME Energy', 2 => 'Harbor & Sons <Insurance>'],
			$this->service($client)->findNames('correspondents', [1, 2, 99]),
		);
	}

	/**
	 * @param array<string, mixed> $options
	 */
	#[DataProvider('localNetwork')]
	public function testTheNamesAllowTheLocalNetworkAsTheSettingsSay(bool $allowLocal, array $options): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/document_types/', self::callback(
				static fn (array $sent): bool => array_intersect_key($sent, ['nextcloud' => true, 'allow_redirects' => true]) === $options,
			))
			->willReturn($this->response(200, self::fixture('paperless-3.3.0-document-types.json')));

		self::assertSame([1 => 'Invoice'], $this->service($client, allowLocal: $allowLocal)->findNames('document_types', [1]));
	}

	/**
	 * A URL of the settings with a slash at its end, as an administrator may type it,
	 * still names the list.
	 */
	public function testTheNamesOfAListTakeTheUrlWithASlashAtItsEnd(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/document_types/')
			->willReturn($this->response(200, self::fixture('paperless-3.3.0-document-types.json')));

		self::assertSame([1 => 'Invoice'], $this->service($client, 'https://paperless.example.com/')->findNames('document_types', [1]));
	}

	public function testOnlyObjectsWithANumberAndANameHaveANameInTheList(): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(200, json_encode(['results' => [
			['id' => '1', 'name' => 'ID as text'],
			['id' => 2],
			['name' => 'No ID'],
			'no object',
			['id' => 3, 'name' => null],
			['id' => 4, 'name' => 'Four'],
		]], JSON_THROW_ON_ERROR)));

		self::assertSame([4 => 'Four'], $this->service($client)->findNames('correspondents', [1, 2, 3, 4]));
	}

	/**
	 * The tags come in one request as well, and the tag of the inbox has no name: it marks
	 * every document that nobody has looked at yet. Only true makes a tag that of the inbox.
	 */
	public function testTheTagOfTheInboxHasNoNameInTheList(): void {
		$tag = static fn (int $id, string $name, mixed $inbox): array => [
			'id' => $id, 'slug' => strtolower($name), 'name' => $name, 'color' => '#a6cee3', 'text_color' => '#000000',
			'match' => '', 'matching_algorithm' => 6, 'is_insensitive' => true, 'is_inbox_tag' => $inbox,
			'document_count' => 1, 'owner' => 2, 'user_can_change' => true, 'parent' => null, 'children' => [],
		];
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/tags/', self::callback(
				static fn (array $options): bool => $options['query'] === ['id__in' => '1,2,3,4', 'page_size' => 4] && $options['timeout'] === 3,
			))
			->willReturn($this->response(200, json_encode(['count' => 4, 'next' => null, 'previous' => null, 'results' => [
				$tag(1, 'Inbox', true),
				$tag(2, 'unpaid', false),
				$tag(3, 'paid', 'true'),
				$tag(4, 'warranty', null),
			]], JSON_THROW_ON_ERROR)));

		self::assertSame([2 => 'unpaid', 3 => 'paid', 4 => 'warranty'], $this->service($client)->findNames('tags', [1, 2, 3, 4]));
	}

	/**
	 * The users of Paperless come page by page, as Paperless numbers them: never by the link
	 * to the next page in its answer, which could name another host. Only a user with a
	 * number and a username counts.
	 */
	public function testTheUsersComePageByPageByTheirNumbers(): void {
		$queries = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$queries): IResponse {
			self::assertSame('https://paperless.example.com/api/users/', $url);
			self::assertSame(3, $options['timeout']);
			$queries[] = $options['query'];

			return $this->response(200, (string)json_encode($options['query']['page'] === 1
				? ['count' => 1002, 'next' => 'https://elsewhere.example.com/api/users/?page=2', 'results' => [
					['id' => 5, 'username' => 'jamie', 'email' => 'jamie@example.com', 'groups' => [2]],
					['id' => '6', 'username' => 'ID as text'],
					['id' => 7],
					'no user',
				]]
				: ['count' => 1002, 'next' => null, 'results' => [['id' => 8, 'username' => 'Sam']]]));
		});

		self::assertSame([5 => 'jamie', 8 => 'Sam'], $this->service($client)->findUsers());
		self::assertSame([['page' => 1, 'page_size' => 1000], ['page' => 2, 'page_size' => 1000]], $queries);
	}

	/**
	 * The check of occ reads the owner of every document, page by page by their numbers,
	 * ordered by ID, with only the fields id and owner, one try each and no place in the
	 * history of the problems of the search.
	 */
	public function testTheOwnersOfTheDocumentsComePageByPageByTheirNumbers(): void {
		$queries = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$queries): IResponse {
			self::assertSame('https://paperless.example.com/api/documents/', $url);
			self::assertSame(10, $options['timeout']);
			$queries[] = $options['query'];

			return $this->response(200, (string)json_encode($options['query']['page'] === 1
				? ['count' => 1001, 'next' => 'https://elsewhere.example.com/api/documents/?page=2', 'results' => [['id' => 1, 'owner' => 5], 'no document', ['id' => 2, 'owner' => null]]]
				: ['count' => 1001, 'next' => null, 'results' => [['id' => 1001, 'owner' => 6]]]));
		});

		self::assertSame([['id' => 1, 'owner' => 5], ['id' => 2, 'owner' => null], ['id' => 1001, 'owner' => 6]], $this->service($client)->findDocumentOwners());
		self::assertSame([
			['ordering' => 'id', 'page' => 1, 'page_size' => 1000, 'fields' => 'id,owner,tags'],
			['ordering' => 'id', 'page' => 2, 'page_size' => 1000, 'fields' => 'id,owner,tags'],
		], $queries);
	}

	/**
	 * More documents than a hundred pages hold are more than the check reads.
	 */
	public function testMoreDocumentsThanTheCheckReadsAreNone(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(100))->method('get')->willReturnCallback(
			fn (): IResponse => $this->response(200, '{"count":200000,"next":"https://paperless.example.com/api/documents/?page=101","results":[]}'),
		);

		$this->expectException(PaperlessRequestException::class);
		$this->expectExceptionMessage('Paperless lists more than 100000 documents.');

		$this->service($client)->findDocumentOwners();
	}

	/**
	 * A request that fails fails them all, without a second try: no search waits for it.
	 */
	public function testTheOwnersOfTheDocumentsGetOneTry(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('get')->willThrowException(new RuntimeException('cURL error 7: Failed to connect'));

		$this->expectException(RuntimeException::class);

		$this->service($client)->findDocumentOwners();
	}

	/**
	 * The tags of Paperless, for the users who may see only the documents with some of them
	 * (decision 0015), come page by page by their numbers, with every tag that the account
	 * may view, the tag of the inbox among them, and a short time, never by the link of the
	 * next page.
	 */
	public function testTheTagsComePageByPageByTheirNumbers(): void {
		$queries = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$queries): IResponse {
			self::assertSame('https://paperless.example.com/api/tags/', $url);
			self::assertSame(3, $options['timeout']);
			$queries[] = $options['query'];

			return $this->response(200, (string)json_encode($options['query']['page'] === 1
				? ['count' => 1002, 'next' => 'https://elsewhere.example.com/api/tags/?page=2', 'results' => [
					['id' => 1, 'name' => 'Inbox', 'is_inbox_tag' => true],
					['id' => '6', 'name' => 'ID as text'],
					['id' => 7],
					'no tag',
				]]
				: ['count' => 1002, 'next' => null, 'results' => [['id' => 8, 'name' => 'Robin']]]));
		});

		self::assertSame([1 => 'Inbox', 8 => 'Robin'], $this->service($client)->findTags());
		self::assertSame([['page' => 1, 'page_size' => 1000], ['page' => 2, 'page_size' => 1000]], $queries);
	}

	/**
	 * More tags than ten pages hold are more than the app reads, and without all of them no
	 * user with tags can tell which documents they may see.
	 */
	public function testMoreTagsThanTheAppReadsAreNone(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(10))->method('get')->willReturnCallback(
			fn (): IResponse => $this->response(200, '{"count":20000,"next":"https://paperless.example.com/api/tags/?page=11","results":[]}'),
		);

		$this->expectException(PaperlessRequestException::class);
		$this->expectExceptionMessage('Paperless lists more than 10000 tags.');

		$this->service($client)->findTags();
	}

	#[DataProvider('usersWithoutSettings')]
	public function testTheTagsNeedTheSettings(string $url, ?string $token): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::never())->method('get');

		self::assertSame([], $this->service($client, $url, $token)->findTags());
	}

	/**
	 * The job of the notifications reads the owners and the tags of the documents whose
	 * files have arrived, as they are now, in one request with one try.
	 */
	public function testTheTagsOfDocumentsComeInOneRequest(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/documents/', self::callback(
				static fn (array $options): bool => $options['query'] === [
					'id__in' => '412,389',
					'page' => 1,
					'page_size' => 2,
					'fields' => 'id,owner,tags',
				],
			))
			->willReturn($this->response(200, (string)json_encode(['count' => 1, 'next' => null, 'results' => [
				['id' => 412, 'owner' => 5, 'tags' => [8]],
			]])));

		self::assertSame([['id' => 412, 'owner' => 5, 'tags' => [8]]], $this->service($client)->findDocumentTags([412, 389]));
	}

	public function testTheTagsOfDocumentsGetOneTry(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('get')->willThrowException(new RuntimeException('cURL error 7: Failed to connect'));

		$this->expectException(RuntimeException::class);

		$this->service($client)->findDocumentTags([412]);
	}

	/**
	 * @return array<string, array{string, int}>
	 */
	public static function similarSources(): array {
		return [
			'a document' => ['412', 412],
			'the largest ID of a document' => ['2147483647', 2147483647],
		];
	}

	/**
	 * The search asks for the document of like:412 with its owner and tags in one request,
	 * by which it decides whether the user may see it before it asks for similar ones (#403).
	 */
	#[DataProvider('similarSources')]
	public function testTheDocumentOfASearchForSimilarOnesComesWithItsOwnerAndTags(string $documentId, int $id): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/documents/', self::callback(
				static fn (array $options): bool => $options['query'] === [
					'id__in' => $documentId,
					'page' => 1,
					'page_size' => 1,
					'fields' => 'id,owner,tags',
				],
			))
			->willReturn($this->response(200, (string)json_encode(['count' => 1, 'next' => null, 'results' => [
				['id' => $id, 'owner' => 5, 'tags' => [8]],
			]])));

		self::assertSame(['id' => $id, 'owner' => 5, 'tags' => [8]], $this->service($client)->findSimilarSource($documentId));
	}

	/**
	 * @return array<string, array{list<array<string, mixed>>}>
	 */
	public static function missingSources(): array {
		return [
			'no document, as Paperless lists one that it does not have or that its account may not view' => [[]],
			'another document' => [[['id' => 413, 'owner' => 5, 'tags' => []]]],
			'a document without a numeric ID' => [[['id' => '412', 'owner' => 5, 'tags' => []]]],
		];
	}

	/**
	 * @param list<array<string, mixed>> $results
	 */
	#[DataProvider('missingSources')]
	public function testADocumentThatPaperlessDoesNotListIsNoSource(array $results): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(200, (string)json_encode(['count' => count($results), 'next' => null, 'results' => $results])));

		self::assertNull($this->service($client)->findSimilarSource('412'));
	}

	/**
	 * An ID larger than any that a document can have names none: Paperless isn't asked.
	 */
	public function testAnIdThatNoDocumentCanHaveAsksNothing(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::never())->method('get');

		self::assertNull($this->service($client)->findSimilarSource('2147483648'));
		self::assertNull($this->service($client)->findSimilarSource('99999999999999999999'));
	}

	/**
	 * A user waits for the document of a search for similar ones, as for the search, so a
	 * request without answer gets a second try.
	 */
	public function testTheDocumentOfASearchForSimilarOnesGetsASecondTry(): void {
		$answer = $this->response(200, '{"count":1,"next":null,"results":[{"id":412,"owner":null,"tags":[]}]}');
		$calls = 0;
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(2))
			->method('get')
			->willReturnCallback(static function () use (&$calls, $answer): IResponse {
				if (++$calls === 1) {
					throw new RuntimeException('cURL error 28: Connection timed out after 3001 milliseconds');
				}

				return $answer;
			});

		self::assertSame(['id' => 412, 'owner' => null, 'tags' => []], $this->service($client)->findSimilarSource('412'));
	}

	/**
	 * More users than ten pages hold are more than the app reads: whom a user of Nextcloud
	 * gets can't be told without all of them.
	 */
	public function testMoreUsersThanTheAppReadsAreNone(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(10))->method('get')->willReturnCallback(
			fn (): IResponse => $this->response(200, '{"count":20000,"next":"https://paperless.example.com/api/users/?page=11","results":[]}'),
		);

		$this->expectException(PaperlessRequestException::class);
		$this->expectExceptionMessage('Paperless lists more than 10000 users.');

		$this->service($client)->findUsers();
	}

	/**
	 * @return array<string, array{string, ?string}>
	 */
	public static function usersWithoutSettings(): array {
		return [
			'no URL' => ['', 'TEST_VALUE'],
			'no token' => ['https://paperless.example.com', null],
		];
	}

	#[DataProvider('usersWithoutSettings')]
	public function testTheUsersNeedTheSettings(string $url, ?string $token): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::never())->method('get');

		self::assertSame([], $this->service($client, $url, $token)->findUsers());
	}

	/**
	 * An account that may not view users gets HTTP 403, which the owners of documents take
	 * for a list that rests.
	 */
	public function testUsersThatTheAccountMayNotViewFailTheRequest(): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(403, '{"detail":"You do not have permission to perform this action."}'));

		try {
			$this->service($client)->findUsers();
			self::fail('The users came without the permission to view them.');
		} catch (PaperlessRequestException $failure) {
			self::assertSame(RequestFailure::Unauthorized, $failure->reason);
		}
	}

	/**
	 * @return array<string, array{list<int>, string, ?string}>
	 */
	public static function lookupsWithoutRequest(): array {
		return [
			'no IDs' => [[], 'https://paperless.example.com', 'TEST_VALUE'],
			'no URL' => [[1], '', 'TEST_VALUE'],
			'no token' => [[1], 'https://paperless.example.com', null],
		];
	}

	/**
	 * @param list<int> $ids
	 */
	#[DataProvider('lookupsWithoutRequest')]
	public function testNamesNeedIdsAndTheSettings(array $ids, string $url, ?string $token): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::never())->method('get');

		self::assertSame([], $this->service($client, $url, $token)->findNames('correspondents', $ids));
	}

	/**
	 * @return array<string, array{int, ?string, RequestFailure, string}>
	 */
	public static function failedLookups(): array {
		return [
			'informational status' => [100, '{"results":[]}', RequestFailure::Http, 'Paperless returned HTTP 100.'],
			'a redirect' => [300, '{"results":[]}', RequestFailure::Redirect, 'Paperless returned HTTP 300.'],
			'no permission' => [403, '{"detail":"You do not have permission to perform this action."}', RequestFailure::Unauthorized, 'Paperless returned HTTP 403.'],
			'server error' => [500, '', RequestFailure::Http, 'Paperless returned HTTP 500.'],
			// Without a body, the lookup decodes an empty text.
			'no body' => [200, null, RequestFailure::NotPaperless, 'Paperless returned no JSON: ' . self::jsonError('')],
			'no JSON' => [200, '<html>', RequestFailure::NotPaperless, 'Paperless returned no JSON: ' . self::jsonError('<html>')],
			'no object' => [200, '"ok"', RequestFailure::NotPaperless, 'Paperless returned an invalid list.'],
			'no results' => [200, '{"count":0}', RequestFailure::NotPaperless, 'Paperless returned an invalid list.'],
			'results that are no list' => [200, '{"results":"none"}', RequestFailure::NotPaperless, 'Paperless returned an invalid list.'],
		];
	}

	#[DataProvider('failedLookups')]
	public function testAWrongAnswerFailsTheLookupWithItsReason(int $status, ?string $body, RequestFailure $reason, string $message): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response($status, $body));

		try {
			$this->service($client)->findNames('correspondents', [1]);
			self::fail('The lookup did not fail.');
		} catch (PaperlessRequestException $exception) {
			self::assertSame($reason, $exception->reason);
			self::assertSame($message, $exception->getMessage());
		}
	}

	/**
	 * Names only add to results that Paperless has just sent: a request without answer
	 * gets no second try and leaves the history of the problems of the search alone.
	 */
	public function testALookupWithoutAnswerGetsNoSecondTry(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->willThrowException(new RuntimeException('cURL error 7: Failed to connect'));

		try {
			$this->service($client)->findNames('correspondents', [1]);
			self::fail('The lookup did not fail.');
		} catch (RuntimeException $error) {
			self::assertSame('cURL error 7: Failed to connect', $error->getMessage());
		}
		self::assertArrayNotHasKey('diagnostics', $this->config->storedValues(AppConstants::APP_ID));
	}

	/**
	 * The dashboard lists the documents that Paperless added last: one page of them, newest
	 * first, with the fields that it shows and the moment that Paperless added each.
	 */
	public function testTheNewestDocumentsComeInOneRequestWithTheFieldsOfTheDashboard(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/documents/', self::callback(
				static fn (array $options): bool => $options['query'] === [
					'ordering' => '-added',
					'page' => 1,
					'page_size' => 25,
					'fields' => 'id,title,added,correspondent,document_type,tags,owner',
				]
					&& $options['headers'] === [
						'Authorization' => 'Token TEST_VALUE',
						'Accept' => 'application/json; version=9',
						'User-Agent' => 'Nextcloud-Paperless-Unified-Search/0.5.1',
					]
					&& $options['connect_timeout'] === 3
					&& $options['timeout'] === 5
					&& $options['http_errors'] === false,
			))
			->willReturn($this->response(200, (string)json_encode(['count' => 2, 'next' => null, 'results' => [
				['id' => 412, 'title' => 'Electricity invoice', 'added' => '2026-08-13T09:12:45.118731+02:00', 'correspondent' => 3, 'document_type' => 1],
				'no document',
				['id' => 389, 'title' => 'Home insurance renewal', 'added' => '2026-07-22T10:00:00+02:00', 'correspondent' => null, 'document_type' => null],
			]]), self::PAPERLESS_3));

		self::assertSame(['count' => 2, 'next' => null, 'results' => [
			['id' => 412, 'title' => 'Electricity invoice', 'added' => '2026-08-13T09:12:45.118731+02:00', 'correspondent' => 3, 'document_type' => 1],
			['id' => 389, 'title' => 'Home insurance renewal', 'added' => '2026-07-22T10:00:00+02:00', 'correspondent' => null, 'document_type' => null],
		]], $this->service($client)->findRecentDocuments(25));
		// The answer names the version of Paperless, which the overview shows.
		self::assertSame('3.3.0', $this->config->stored(AppConstants::APP_ID, 'paperless_version'));
	}

	/**
	 * For a user with tags, the dashboard asks for the newest documents with one of them.
	 */
	public function testTheNewestDocumentsTakeFilters(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/documents/', self::callback(
				static fn (array $options): bool => $options['query'] === [
					'ordering' => '-added',
					'page' => 1,
					'page_size' => 25,
					'fields' => 'id,title,added,correspondent,document_type,tags,owner',
					'tags__id__in' => '4,9',
				],
			))
			->willReturn($this->response(200, '{"count":0,"next":null,"results":[]}'));

		self::assertSame(self::NO_RESULTS, $this->service($client)->findRecentDocuments(25, [PaperlessApiService::TAGS_ANY => '4,9']));
	}

	/**
	 * While too few of the newest documents have a file that a user can open, the dashboard
	 * asks for the next older ones, a page further, and for the newest documents of the
	 * user's own owners; next says whether Paperless has a further page.
	 */
	public function testTheNewestDocumentsComePageByPageAndOfSomeOwners(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with('https://paperless.example.com/api/documents/', self::callback(
				static fn (array $options): bool => $options['query'] === [
					'ordering' => '-added',
					'page' => 3,
					'page_size' => 25,
					'fields' => 'id,title,added,correspondent,document_type,tags,owner',
					'owner__id__in' => '5,7',
				],
			))
			->willReturn($this->response(200, '{"count":80,"next":"https://paperless.example.com/api/documents/?page=4","results":[{"id":5,"title":"Older"}]}'));

		self::assertSame(
			['count' => 80, 'next' => 'https://paperless.example.com/api/documents/?page=4', 'results' => [['id' => 5, 'title' => 'Older']]],
			$this->service($client)->findRecentDocuments(25, [PaperlessApiService::OWNERS_ANY => '5,7'], 3),
		);
	}

	/**
	 * @return array<string, array{int, int}>
	 */
	public static function recentCounts(): array {
		return [
			'none' => [0, 1],
			'a few' => [7, 7],
			'more than Paperless sends on one page' => [500, 100],
		];
	}

	#[DataProvider('recentCounts')]
	public function testTheNewestDocumentsAreOnePageOfPaperless(int $count, int $pageSize): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with(self::anything(), self::callback(static fn (array $options): bool => $options['query']['page_size'] === $pageSize))
			->willReturn($this->response(200, self::NO_DOCUMENTS));

		self::assertSame(self::NO_RESULTS, $this->service($client)->findRecentDocuments($count));
	}

	/**
	 * @param array<string, mixed> $options
	 */
	#[DataProvider('localNetwork')]
	public function testTheNewestDocumentsAllowTheLocalNetworkAsTheSettingsSay(bool $allowLocal, array $options): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with(self::anything(), self::callback(
				static fn (array $sent): bool => array_intersect_key($sent, ['nextcloud' => true, 'allow_redirects' => true]) === $options,
			))
			->willReturn($this->response(200, self::NO_DOCUMENTS));

		self::assertSame(self::NO_RESULTS, $this->service($client, allowLocal: $allowLocal)->findRecentDocuments(25));
	}

	/**
	 * The dashboard waits for the answer: a request without answer gets no second try and
	 * leaves the history of the problems of the search alone.
	 */
	public function testTheNewestDocumentsWithoutAnswerGetNoSecondTry(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->willThrowException(new RuntimeException('cURL error 7: Failed to connect'));

		try {
			$this->service($client)->findRecentDocuments(25);
			self::fail('The request did not fail.');
		} catch (RuntimeException $error) {
			self::assertSame('cURL error 7: Failed to connect', $error->getMessage());
		}
		self::assertNull($this->history());
	}

	/**
	 * @return array<string, array{int, ?string, RequestFailure, string}>
	 */
	public static function failedRecentDocuments(): array {
		return [
			'a refused token' => [401, '{"detail":"Invalid token."}', RequestFailure::Unauthorized, 'Paperless returned HTTP 401.'],
			// Without a search, HTTP 400 and 404 are failures as well.
			'a refused request' => [400, '{"query":["Invalid."]}', RequestFailure::Http, 'Paperless returned HTTP 400.'],
			'no such page' => [404, '{"detail":"Not found."}', RequestFailure::NotFound, 'Paperless returned HTTP 404.'],
			'a page of a proxy' => [200, '<html>', RequestFailure::NotPaperless, 'Paperless returned no JSON: ' . self::jsonError('<html>')],
		];
	}

	#[DataProvider('failedRecentDocuments')]
	public function testAWrongAnswerFailsTheNewestDocumentsWithItsReason(int $status, ?string $body, RequestFailure $reason, string $message): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response($status, $body));

		try {
			$this->service($client)->findRecentDocuments(25);
			self::fail('The request did not fail.');
		} catch (PaperlessRequestException $exception) {
			self::assertSame($reason, $exception->reason);
			self::assertSame($message, $exception->getMessage());
		}
	}

	public function testTheNewestDocumentsNeedTheSettings(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::never())->method('get');

		$this->expectException(UnexpectedValueException::class);
		$this->service($client, token: null)->findRecentDocuments(25);
	}

	/**
	 * The body of an answer of a real Paperless-ngx in tests/Unit/fixtures.
	 */
	private static function fixture(string $name): string {
		$body = file_get_contents(__DIR__ . '/../fixtures/' . $name);
		self::assertIsString($body);

		return $body;
	}

	/**
	 * The rejection of a search that Paperless refused.
	 */
	/**
	 * The documents of the tab in the sidebar of Files and of the previews of links, each as
	 * the request for it, what of an answer counts, and what an ID that no document can have
	 * costs: nothing.
	 */
	public function testAsksForTheDocumentsOfTheTabAndOfLinks(): void {
		$queries = [];
		$client = $this->createStub(IClient::class);
		// Other documents than those asked for, as of a Paperless that ignores a filter.
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$queries): IResponse {
			$queries[] = $options['query'];

			return $this->response(200, '{"count":3,"next":null,"results":[{"id":5,"archive_serial_number":12},{"id":"412","archive_serial_number":1287},{"id":412,"archive_serial_number":1287}]}');
		});
		$service = $this->service($client);
		$invoice = ['id' => 412, 'archive_serial_number' => 1287];

		self::assertSame($invoice, $service->findDocument(412, false, true));
		self::assertNull($service->findDocument(2147483647, true, false));
		self::assertNull($service->findDocument(2147483648, true, true));
		self::assertSame([412 => $invoice], $service->findLinkedDocuments([412, 413]));
		self::assertSame([412 => $invoice], $service->findDocumentByArchiveNumber(1287));
		self::assertSame([], $service->findDocumentByArchiveNumber(1288));
		self::assertSame([
			['id__in' => '412', 'page' => 1, 'page_size' => 1, 'fields' => 'id,title,created,correspondent,document_type,tags,owner,notes'],
			['id__in' => '2147483647', 'page' => 1, 'page_size' => 1, 'fields' => 'id,title,created,correspondent,document_type,tags,owner,archive_serial_number,custom_fields'],
			['id__in' => '412,413', 'page' => 1, 'page_size' => 2, 'fields' => 'id,title,owner,tags'],
			['archive_serial_number' => 1287, 'page' => 1, 'page_size' => 1, 'fields' => 'id,title,created,correspondent,document_type,tags,owner,archive_serial_number'],
			['archive_serial_number' => 1288, 'page' => 1, 'page_size' => 1, 'fields' => 'id,title,created,correspondent,document_type,tags,owner,archive_serial_number'],
		], $queries);
	}

	/**
	 * A user waits for each of them, so none is asked for a second time.
	 */
	public function testTheDocumentsOfTheTabAndOfLinksGetOneTry(): void {
		$requests = 0;
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(static function () use (&$requests): never {
			$requests++;
			throw new RuntimeException('cURL error 7: Failed to connect');
		});
		$service = $this->service($client);

		foreach ([
			static fn (): ?array => $service->findDocument(412, true, true),
			static fn (): array => $service->findLinkedDocuments([412]),
			static fn (): array => $service->findDocumentByArchiveNumber(1287),
		] as $place => $question) {
			try {
				$question();
				self::fail('The request got an answer.');
			} catch (RuntimeException) {
				self::assertSame($place + 1, $requests);
			}
		}
	}

	private function rejectedSearch(IClient $client, string $term, int $page = 1): PaperlessQueryRejected {
		try {
			$this->service($client)->searchDocuments($term, $page, 25);
		} catch (PaperlessQueryRejected $rejection) {
			return $rejection;
		}

		self::fail('Paperless did not reject the search.');
	}

	/**
	 * A Paperless that answers the test of the connection gets searches again at once,
	 * also while they rest after a request without answer, as after a save of the
	 * settings (#417).
	 */
	public function testATestOfTheConnectionThatPaperlessAnswersEndsTheRestOfTheSearch(): void {
		$rest = $this->searchRest();
		$rest->restAfter('https://paperless.example.com', new RuntimeException('cURL error 28: Operation timed out'));
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(200, '{"count": 0, "results": []}'));

		$this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false);

		self::assertFalse($rest->isResting('https://paperless.example.com'));
	}

	/**
	 * A test of the connection that fails, also one that Paperless answers with a refusal,
	 * leaves the rest of the search as it is.
	 */
	public function testAFailedTestOfTheConnectionLeavesTheRestOfTheSearch(): void {
		$rest = $this->searchRest();
		$rest->restAfter('https://paperless.example.com', new RuntimeException('cURL error 28: Operation timed out'));
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(401, '{"detail":"Invalid token."}'));

		$this->failedConnectionTest($client);

		self::assertTrue($rest->isResting('https://paperless.example.com'));
	}

	public function testATestOfTheConnectionWithoutAnswerGetsASecondTry(): void {
		$documents = 0;
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url) use (&$documents): IResponse {
			if (str_ends_with($url, '/api/documents/') && ++$documents === 1) {
				throw new RuntimeException('Connection refused');
			}

			return $this->response(200, '{"count": 0, "results": []}');
		});

		$this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false);

		self::assertSame(2, $documents);
	}

	/**
	 * The job of the notifications asks for the newest documents by their IDs, with their
	 * titles alone, in one try: nobody waits for it.
	 */
	public function testTheNewestDocumentsComeByTheirIdsWithTheirTitles(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with(
				'https://paperless.example.com/api/documents/',
				self::callback(static fn (array $options): bool => $options['query'] === ['ordering' => '-id', 'page' => 1, 'page_size' => 100, 'fields' => 'id,title,owner,added', 'added__date__gte' => '2026-10-07']
					&& $options['timeout'] === 10),
			)
			->willReturn($this->response(200, (string)json_encode(['count' => 1, 'next' => null, 'results' => [['id' => 412, 'title' => 'Electricity invoice'], 'no document']]), self::PAPERLESS_3));

		self::assertSame([['id' => 412, 'title' => 'Electricity invoice']], $this->service($client)->findNewestDocuments(100, '2026-10-07'));
		self::assertSame('3.3.0', $this->config->stored(AppConstants::APP_ID, 'paperless_version'));
	}

	/**
	 * @return array<string, array{int, int}>
	 */
	public static function newestCounts(): array {
		return [
			'one' => [1, 1],
			'none' => [0, 1],
			'the most' => [100, 100],
			'too many' => [101, 100],
		];
	}

	#[DataProvider('newestCounts')]
	public function testTheNewestDocumentsAreAsManyAsAskedForWithinAPage(int $count, int $pageSize): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with(self::anything(), self::callback(static fn (array $options): bool => $options['query'] === ['ordering' => '-id', 'page' => 1, 'page_size' => $pageSize, 'fields' => 'id,title,owner,added']))
			->willReturn($this->response(200, '{"results": []}'));

		self::assertSame([], $this->service($client)->findNewestDocuments($count, null));
	}

	public function testTheNewestDocumentsGetOneTryAndNoPlaceInTheHistory(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('get')->willThrowException(new RuntimeException('Connection refused'));

		try {
			$this->service($client)->findNewestDocuments(100, null);
			self::fail('The request did not fail.');
		} catch (RuntimeException $error) {
			self::assertSame('Connection refused', $error->getMessage());
		}
		self::assertNull($this->history());
	}

	/**
	 * A saved search asks only about the documents in question, in one try and with their
	 * IDs alone, and what it finds is what counts.
	 */
	public function testASavedSearchSaysWhichOfTheDocumentsItFinds(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with(
				'https://paperless.example.com/api/documents/',
				self::callback(static fn (array $options): bool => $options['query'] === ['query' => 'tag:unpaid', 'id__in' => '413,412,389', 'page' => 1, 'page_size' => 3, 'fields' => 'id']),
			)
			->willReturn($this->response(200, (string)json_encode(['count' => 3, 'next' => null, 'results' => [['id' => 413], ['id' => '412'], ['title' => 'no ID'], ['id' => 389]]])));

		self::assertSame([413, 389], $this->service($client)->findMatchingDocuments('tag:unpaid', [413, 412, 389]));
	}

	/**
	 * A saved search for the marker of a document finds that one among the new ones, without
	 * a request: Paperless takes one list of IDs, not two.
	 */
	public function testASavedSearchForAMarkerAsksPaperlessNothing(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::never())->method('get');
		$service = $this->service($client);

		self::assertSame([412], $service->findMatchingDocuments('[P412]', [413, 412]));
		self::assertSame([], $service->findMatchingDocuments('[P412]', [413]));
	}

	/**
	 * @return array<string, array{string, array<string, string>}>
	 */
	public static function markerTerms(): array {
		return [
			'the marker of a file' => ['[P412]', ['id__in' => '412']],
			'in small letters, with spaces around it' => [' [p412] ', ['id__in' => '412']],
			'the largest ID' => ['[P2147483647]', ['id__in' => '2147483647']],
			'an ID that no document can have' => ['[P2147483648]', ['query' => '[P2147483648]']],
			'a leading zero' => ['[P012]', ['query' => '[P012]']],
			'without brackets, as the number of a part' => ['P412', ['query' => 'P412']],
			'beside a word' => ['invoice [P412]', ['query' => 'invoice [P412]']],
		];
	}

	/**
	 * The whole marker of a document asks Paperless for that one by its ID, with the fields
	 * and the filters of a search; anything else is a search like any other.
	 *
	 * @param array<string, string> $asked
	 */
	#[DataProvider('markerTerms')]
	public function testTheMarkerOfADocumentAsksForThatOneAlone(string $term, array $asked): void {
		$queries = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$queries): IResponse {
			$queries[] = $options['query'];

			return $this->response(200, '{"count": 1, "results": [{"id": 412}]}');
		});

		self::assertSame([['id' => 412]], $this->service($client)->searchDocuments($term, 1, 25, ['tags__id__in' => '8'])['results']);

		self::assertSame([$asked + ['page' => 1, 'page_size' => 25, 'fields' => 'id,title,created,correspondent,document_type,tags,owner,__search_hit__', 'tags__id__in' => '8']], $queries);
	}

	/**
	 * The search of a user on the dashboard lists the latest documents first, in one try of
	 * five seconds.
	 */
	public function testTheSearchOfTheDashboardListsTheLatestDocumentsFirst(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with(
				'https://paperless.example.com/api/documents/',
				self::callback(static fn (array $options): bool => $options['query'] === ['query' => 'tag:unpaid', 'page' => 2, 'page_size' => 25, 'fields' => 'id,title,created,correspondent,document_type,tags,owner', 'ordering' => '-created', 'tags__id__in' => '8']
					&& $options['timeout'] === 5),
			)
			->willReturn($this->response(200, '{"count": 26, "next": null, "results": [{"id": 412, "__search_hit__": {"highlights": "Total due <b>84.30</b>"}}]}', self::PAPERLESS_3));

		// Without the excerpt, which Paperless sends unasked: the cache would keep it.
		self::assertSame(['count' => 26, 'next' => null, 'results' => [['id' => 412]]], $this->service($client)->findListedDocuments('tag:unpaid', 25, ['tags__id__in' => '8'], 2));
		self::assertSame('3.3.0', $this->config->stored(AppConstants::APP_ID, 'paperless_version'));
	}

	/**
	 * @return array<string, array{int, int}>
	 */
	public static function listedCounts(): array {
		return ['none' => [0, 1], 'the most' => [100, 100], 'too many' => [101, 100]];
	}

	#[DataProvider('listedCounts')]
	public function testTheSearchOfTheDashboardAsksForAPageAtMost(int $count, int $pageSize): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with(self::anything(), self::callback(static fn (array $options): bool => $options['query']['page_size'] === $pageSize && $options['query']['page'] === 1))
			->willReturn($this->response(200, '{"results": []}'));

		$this->service($client)->findListedDocuments('tax', $count);
	}

	/**
	 * A term that Paperless can't read stays one: the personal settings refuse it, and the
	 * simple mode would list other documents than the user asked for.
	 */
	public function testTheSearchOfTheDashboardGoesToNoSimpleMode(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('get')->willReturn($this->response(400, '{"query": ["Invalid"]}', self::PAPERLESS_3));

		$this->expectException(PaperlessQueryRejected::class);
		$this->service($client)->findListedDocuments('tax created:[2026 to', 25);
	}

	public function testTheSearchOfTheDashboardGetsOneTryAndNoPlaceInTheHistory(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('get')->willThrowException(new RuntimeException('Connection refused'));

		$this->expectException(RuntimeException::class);
		try {
			$this->service($client)->findListedDocuments('tax', 25);
		} finally {
			self::assertNull($this->history());
		}
	}

	public function testASavedSearchGetsOneTryAndNoPlaceInTheHistory(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('get')->willThrowException(new RuntimeException('Connection refused'));

		$this->expectException(RuntimeException::class);
		try {
			$this->service($client)->findMatchingDocuments('tag:unpaid', [413]);
		} finally {
			self::assertNull($this->history());
		}
	}

	/**
	 * A saved search that Paperless 3 refuses in its advanced syntax goes to its simple mode,
	 * as a search of the user does.
	 */
	public function testASavedSearchThatPaperlessRefusesGoesToItsSimpleMode(): void {
		$queries = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$queries): IResponse {
			$queries[] = $options['query'];

			return count($queries) === 1
				? $this->response(400, '{"query": ["Invalid"]}', self::PAPERLESS_3)
				: $this->response(200, '{"results": [{"id": 413}]}', self::PAPERLESS_3);
		});

		self::assertSame([413], $this->service($client)->findMatchingDocuments('tax created:[2026 to', [413]));
		self::assertSame(['text' => 'tax', 'id__in' => '413', 'page' => 1, 'page_size' => 1, 'fields' => 'id'], $queries[1]);
	}

	public function testASavedSearchThatAnOlderPaperlessRefusesFails(): void {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(400, '{"query": ["Invalid"]}'));

		$this->expectException(PaperlessQueryRejected::class);
		$this->service($client)->findMatchingDocuments('created:[2026 to', [413]);
	}

	/**
	 * The personal settings check a saved search with a page of one document and its ID
	 * alone, in one try and with no place in the history.
	 */
	public function testTheCheckOfASavedSearchAsksForOneDocument(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())
			->method('get')
			->with(
				'https://paperless.example.com/api/documents/',
				self::callback(static fn (array $options): bool => $options['query'] === ['query' => 'tag:unpaid', 'page' => 1, 'page_size' => 1, 'fields' => 'id']),
			)
			->willReturn($this->response(200, self::NO_DOCUMENTS, self::PAPERLESS_3));

		$this->service($client)->checkSavedSearch('tag:unpaid');

		self::assertNull($this->history());
	}

	/**
	 * A search that Paperless 3 refuses in its advanced syntax fails its check, without the
	 * request of the simple mode, which would look for other documents than those meant.
	 */
	public function testTheCheckOfASavedSearchStaysInTheAdvancedSyntax(): void {
		$client = $this->createMock(IClient::class);
		$client->expects(self::once())->method('get')->willReturn($this->response(400, self::INVALID_DATE, self::PAPERLESS_3));

		$this->expectException(PaperlessQueryRejected::class);
		try {
			$this->service($client)->checkSavedSearch('tax created:[2026 to');
		} finally {
			self::assertNull($this->history());
		}
	}

	public function testTheCheckOfASearchForSimilarDocumentsAsksForThem(): void {
		$queries = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$queries): IResponse {
			$queries[] = $options['query'];

			return $this->response(403, 'Invalid more_like_id', self::PAPERLESS_3);
		});

		try {
			$this->service($client)->checkSavedSearch('like:412');
			self::fail('The check did not fail.');
		} catch (PaperlessQueryRejected $rejection) {
			self::assertTrue($rejection->refusesTheDocument());
		}
		self::assertSame([['more_like_id' => '412', 'page' => 1, 'page_size' => 1, 'fields' => 'id']], $queries);
	}

	/**
	 * @return array<string, array{?array{string, string}, string}>
	 */
	public static function storedVersions(): array {
		return [
			'before Paperless named its version' => [null, 'application/json; version=9'],
			'Paperless 2' => [['2.20.13', '9'], 'application/json; version=9'],
			'Paperless 3' => [['3.3.0', '10'], 'application/json; version=10'],
			'a Paperless newer than the app' => [['4.0.0', '11'], 'application/json; version=10'],
		];
	}

	/**
	 * Once Paperless named version 10 of its API, every request asks for it: Paperless 3
	 * then leaves out the IDs of every document that matches, which it adds in version 9 to
	 * each page of each search. The advanced query, its simple mode and the names alike.
	 *
	 * @param ?array{string, string} $stored the version and the one of the API that Paperless named last
	 */
	#[DataProvider('storedVersions')]
	public function testEveryRequestAsksForTheVersionOfTheApiThatPaperlessNamedLast(?array $stored, string $accept): void {
		if ($stored !== null) {
			$this->config
				->seed(AppConstants::APP_ID, 'paperless_version', $stored[0])
				->seed(AppConstants::APP_ID, 'paperless_api_version', $stored[1]);
		}
		$accepted = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$accepted): IResponse {
			$accepted[] = $options['headers']['Accept'];
			if (str_ends_with($url, '/api/tags/')) {
				return $this->response(200, '{"count":1,"next":null,"results":[{"id":8,"name":"Bills"}]}');
			}

			return isset($options['query']['query'])
				? $this->response(400, self::INVALID_DATE, self::PAPERLESS_3)
				: $this->response(200, self::NO_DOCUMENTS, self::PAPERLESS_3);
		});
		$service = $this->service($client);

		$service->searchDocuments('invoice created:[2026 to', 1, 5);
		$this->config->seed(AppConstants::APP_ID, 'paperless_version', $stored[0] ?? '')->seed(AppConstants::APP_ID, 'paperless_api_version', $stored[1] ?? '');
		$service->findNames('tags', [8]);

		self::assertSame([$accept, $accept, $accept], $accepted);
	}

	/**
	 * The first answer of Paperless 3 names version 10 of its API, which the next request
	 * asks for.
	 */
	public function testAfterTheFirstAnswerOfPaperless3TheNextRequestAsksForVersion10(): void {
		$accepted = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$accepted): IResponse {
			$accepted[] = $options['headers']['Accept'];

			return $this->response(200, self::NO_DOCUMENTS, self::PAPERLESS_3);
		});
		$service = $this->service($client);

		$service->searchDocuments('invoice', 1, 5);
		$service->searchDocuments('invoice', 1, 5);

		self::assertSame(['application/json; version=9', 'application/json; version=10'], $accepted);
	}

	/**
	 * A Paperless that no longer speaks the version of the API that its last answer named,
	 * as after an update or a restore of an older one, refuses it with HTTP 406: the test
	 * of the connection asks once for the other version, and its further requests ask for
	 * that one too.
	 *
	 * @return array<string, array{?array{string, string}, string, array<string, string>, list<string>}>
	 */
	public static function refusedVersions(): array {
		return [
			'a Paperless that no longer speaks version 9' => [null, 'application/json; version=9', ['X-Version' => '4.0.0', 'X-Api-Version' => '11'], ['application/json; version=9', 'application/json; version=10', 'application/json; version=10']],
			'a Paperless 2 in place of a Paperless 3' => [['3.3.0', '10'], 'application/json; version=10', self::PAPERLESS_2, ['application/json; version=10', 'application/json; version=9', 'application/json; version=9']],
		];
	}

	/**
	 * @param ?array{string, string} $stored the version and the one of the API that Paperless named last
	 * @param array<string, string> $headers the version that Paperless names in its answers
	 * @param list<string> $expected
	 */
	#[DataProvider('refusedVersions')]
	public function testTheTestOfTheConnectionAsksForTheOtherVersionOnceWhenPaperlessRefusesOne(?array $stored, string $refused, array $headers, array $expected): void {
		if ($stored !== null) {
			$this->config
				->seed(AppConstants::APP_ID, 'paperless_version', $stored[0])
				->seed(AppConstants::APP_ID, 'paperless_api_version', $stored[1]);
		}
		$accepted = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$accepted, $refused, $headers): IResponse {
			$accepted[] = $options['headers']['Accept'];
			if ($options['headers']['Accept'] === $refused) {
				return $this->response(406, '{"detail":"Invalid version in \"Accept\" header."}');
			}

			return $this->response(200, str_ends_with($url, '/api/ui_settings/') ? self::SUPERUSER : self::FIRST_DOCUMENT, $headers);
		});

		$status = $this->service($client)->probeTheSettings();

		self::assertSame($expected, $accepted);
		self::assertSame(3, $status->documents);
		self::assertSame([$headers['X-Version'], $headers['X-Api-Version']], [$this->config->stored(AppConstants::APP_ID, 'paperless_version'), $this->config->stored(AppConstants::APP_ID, 'paperless_api_version')]);
	}

	/**
	 * A Paperless that refuses both versions of the API fails the test with the refusal of
	 * the version that it named last: a Paperless 3 that no longer speaks version 10 is newer
	 * than the app, and one that never named its version most likely older than 2.16.
	 *
	 * @return array<string, array{?array{string, string}, RequestFailure}>
	 */
	public static function bothVersionsRefused(): array {
		return [
			'a Paperless that named version 10' => [['3.3.0', '10'], RequestFailure::NewerApi],
			'a Paperless that named no version' => [null, RequestFailure::UnsupportedVersion],
		];
	}

	/**
	 * @param ?array{string, string} $stored the version and the one of the API that Paperless named last
	 */
	#[DataProvider('bothVersionsRefused')]
	public function testAPaperlessThatRefusesBothVersionsNamesTheRefusalOfTheVersionThatItNamedLast(?array $stored, RequestFailure $reason): void {
		if ($stored !== null) {
			$this->config
				->seed(AppConstants::APP_ID, 'paperless_version', $stored[0])
				->seed(AppConstants::APP_ID, 'paperless_api_version', $stored[1]);
		}
		$client = $this->createMock(IClient::class);
		$client->expects(self::exactly(2))
			->method('get')
			->willReturn($this->response(406, '{"detail":"Invalid version in \"Accept\" header."}'));

		$exception = $this->failedConnectionTest($client);

		self::assertSame([$reason, 406], [$exception->reason, $exception->status]);
	}

	/**
	 * A second try that Paperless fails for another reason than the version names that
	 * reason.
	 */
	public function testASecondTryThatFailsOtherwiseNamesItsOwnReason(): void {
		$answers = [$this->response(406, ''), $this->response(401, '{"detail":"Invalid token."}')];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(static function () use (&$answers): IResponse {
			$answer = array_shift($answers);
			self::assertNotNull($answer);

			return $answer;
		});

		$exception = $this->failedConnectionTest($client);

		self::assertSame([RequestFailure::Unauthorized, 401], [$exception->reason, $exception->status]);
	}

	/**
	 * A search and a list of names that Paperless refuses in version 10 of the API, after
	 * it named that version, fail as a Paperless that is newer than the app; a search never
	 * tries the other version, which only the test of the connection does.
	 */
	public function testARequestThatPaperlessRefusesInVersion10FailsAsAPaperlessNewerThanTheApp(): void {
		$this->config
			->seed(AppConstants::APP_ID, 'paperless_version', '3.3.0')
			->seed(AppConstants::APP_ID, 'paperless_api_version', '10');
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturn($this->response(406, '{"detail":"Invalid version in \"Accept\" header."}'));
		$service = $this->service($client);

		$failures = [];
		foreach ([static fn () => $service->searchDocuments('invoice', 1, 5), static fn () => $service->findNames('tags', [8])] as $request) {
			try {
				$request();
				self::fail('Paperless answered.');
			} catch (PaperlessRequestException $exception) {
				$failures[] = [$exception->reason, $exception->status];
			}
		}

		self::assertSame([[RequestFailure::NewerApi, 406], [RequestFailure::NewerApi, 406]], $failures);
	}

	/**
	 * occ paperless_unified_search:check compares the IDs of the documents with the files.
	 * Version 10 of the API lists them in no field all, so the test asks for the pages of
	 * the documents with their IDs alone, by ID, as for their owners; the further requests
	 * of the test ask for version 10 as well.
	 */
	public function testTheCheckReadsTheIdsOfTheDocumentsFromTheirPagesInVersion10(): void {
		$this->config
			->seed(AppConstants::APP_ID, 'paperless_version', '3.3.0')
			->seed(AppConstants::APP_ID, 'paperless_api_version', '10');
		$requests = [];
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$requests): IResponse {
			$requests[] = [$options['headers']['Accept'], $options['query']];
			if (str_ends_with($url, '/api/ui_settings/')) {
				return $this->response(200, self::SUPERUSER, self::PAPERLESS_3);
			}

			return match ($options['query']['page'] ?? null) {
				1 => $this->response(200, ($options['query']['ordering'] ?? '') === 'id'
					? '{"count":3,"next":"https://paperless.example.com/api/documents/?page=2","results":[{"id":1},{"id":2}]}'
					: self::FIRST_DOCUMENT, self::PAPERLESS_3),
				default => $this->response(200, '{"count":3,"next":null,"results":[{"id":3}]}', self::PAPERLESS_3),
			};
		});

		$status = $this->service($client)->probeTheSettings(withDocumentIds: true);

		self::assertSame([1, 2, 3], $status->documentIds);
		self::assertSame(3, $status->documents);
		self::assertSame([
			['application/json; version=10', ['page' => 1, 'page_size' => 1, 'fields' => 'id']],
			['application/json; version=10', []],
			['application/json; version=10', ['ordering' => 'id', 'page' => 1, 'page_size' => 1000, 'fields' => 'id']],
			['application/json; version=10', ['ordering' => 'id', 'page' => 2, 'page_size' => 1000, 'fields' => 'id']],
		], $requests);
	}

	/**
	 * Only the check asks for the IDs, only in version 10, and only where the first answer
	 * names none; a page of them that fails, or that names a document without an ID, leaves
	 * them unknown, and the check compares by the number of documents.
	 *
	 * @return array<string, array{?array{string, string}, bool, string, ?string, ?list<int>, int}>
	 */
	public static function idsOfTheCheck(): array {
		return [
			'not for the check' => [['3.3.0', '10'], false, self::FIRST_DOCUMENT, null, null, 2],
			'in version 9' => [null, true, self::FIRST_DOCUMENT, null, null, 2],
			'from the field all' => [['3.3.0', '10'], true, '{"count":3,"next":null,"all":[1,2,3],"results":[{"id":3}]}', null, [1, 2, 3], 2],
			'a page that fails' => [['3.3.0', '10'], true, self::FIRST_DOCUMENT, 'Server Error', null, 3],
			'a document without an ID' => [['3.3.0', '10'], true, self::FIRST_DOCUMENT, '{"count":3,"next":null,"results":[{"id":1},{"title":"Two"},{"id":3}]}', null, 3],
		];
	}

	/**
	 * @param ?array{string, string} $stored the version and the one of the API that Paperless named last
	 * @param ?string $page the answer to the page of the IDs, as HTTP 500 when it isn't JSON
	 * @param ?list<int> $ids
	 */
	#[DataProvider('idsOfTheCheck')]
	public function testTheIdsOfTheDocumentsComeOnlyWhereTheCheckNeedsThem(?array $stored, bool $withDocumentIds, string $first, ?string $page, ?array $ids, int $requests): void {
		if ($stored !== null) {
			$this->config
				->seed(AppConstants::APP_ID, 'paperless_version', $stored[0])
				->seed(AppConstants::APP_ID, 'paperless_api_version', $stored[1]);
		}
		$asked = 0;
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options) use (&$asked, $first, $page): IResponse {
			$asked++;
			if (str_ends_with($url, '/api/ui_settings/')) {
				return $this->response(200, self::SUPERUSER, self::PAPERLESS_3);
			}
			if (($options['query']['ordering'] ?? '') !== 'id') {
				return $this->response(200, $first, self::PAPERLESS_3);
			}

			return $page !== null && str_starts_with($page, '{') ? $this->response(200, $page, self::PAPERLESS_3) : $this->response(500, $page);
		});

		$status = $this->service($client)->probeTheSettings($withDocumentIds);

		self::assertSame($ids, $status->documentIds);
		self::assertSame($requests, $asked);
	}

	/**
	 * Nextcloud logs an exception with the arguments of its trace, where PHP keeps them: the
	 * token is in none of those of the client, whatever fails.
	 */
	public function testNoTraceHoldsTheToken(): void {
		$sensitive = 0;
		foreach ((new ReflectionClass(PaperlessApiService::class))->getMethods() as $method) {
			foreach ($method->getParameters() as $parameter) {
				if (in_array($parameter->getName(), ['token', 'secrets', 'options'], true)) {
					self::assertCount(1, $parameter->getAttributes(SensitiveParameter::class), $method->getName() . '() takes $' . $parameter->getName());
					$sensitive++;
				}
			}
		}
		self::assertGreaterThan(5, $sensitive);
	}

	/**
	 * The exception of a test of the connection that failed.
	 */
	private function failedConnectionTest(IClient $client): PaperlessRequestException {
		try {
			$this->service($client)->probe('https://paperless.example.com', 'TEST_VALUE', false);
		} catch (PaperlessRequestException $exception) {
			return $exception;
		}

		self::fail('The test of the connection did not fail.');
	}

	private function service(
		IClient $client,
		string $url = 'https://paperless.example.com',
		?string $token = 'TEST_VALUE',
		bool $allowLocal = false,
		?IAppManager $appManager = null,
	): PaperlessApiService {
		$config = $this->config
			->seed(AppConstants::APP_ID, 'paperless_url', $url)
			->seed(AppConstants::APP_ID, 'allow_local', $allowLocal);

		$credentials = $this->createStub(ICredentialsManager::class);
		$credentials->method('retrieve')->willReturn($token);

		$clientService = $this->createStub(IClientService::class);
		$clientService->method('newClient')->willReturn($client);

		$clock = $this->createStub(ITimeFactory::class);
		$clock->method('getTime')->willReturn(self::NOW);
		$clock->method('now')->willReturnCallback(function (): DateTimeImmutable {
			$time = DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', array_shift($this->readings) ?? self::NOW));
			self::assertInstanceOf(DateTimeImmutable::class, $time);

			return $time;
		});

		if ($appManager === null) {
			$appManager = $this->createStub(IAppManager::class);
			$appManager->method('getAppVersion')->willReturn('0.5.1');
		}

		return new PaperlessApiService(
			new ConfigService($config, $credentials, $this->createStub(IUserManager::class), $this->createStub(LoggerInterface::class), $this->createStub(IConfig::class)),
			$clientService,
			new SearchDiagnostics($config, $clock, $this->createStub(ICacheFactory::class)),
			$clock,
			$appManager,
			$this->searchRest(),
		);
	}

	/**
	 * The rest of the search, in the distributed cache of the test.
	 */
	private function searchRest(): SearchRest {
		$cacheFactory = $this->createStub(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->cache);

		return new SearchRest($cacheFactory, $this->createStub(LoggerInterface::class));
	}

	/**
	 * The history of the diagnostics as the app stored it, or null while it stored none.
	 *
	 * @return ?array<array-key, mixed>
	 */
	private function history(): ?array {
		$history = $this->config->stored(AppConstants::APP_ID, 'diagnostics');

		return is_array($history) ? $history : null;
	}

	/**
	 * An answer of Paperless that hands out its body once, as the client of Nextcloud does,
	 * which reads it from its stream: each later read gets an empty body.
	 *
	 * @param array<string, string> $headers by name
	 */
	private function response(int $status, ?string $body, array $headers = []): IResponse {
		$response = $this->createStub(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$read = false;
		$response->method('getBody')->willReturnCallback(static function () use (&$read, $body): ?string {
			$first = !$read;
			$read = true;

			return $first ? $body : '';
		});
		$response->method('getHeader')->willReturnCallback(static fn (string $name): string => $headers[$name] ?? '');

		return $response;
	}
}
