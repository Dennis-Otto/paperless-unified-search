<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Command;

use DateTimeImmutable;
use JsonSerializable;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * What occ paperless_unified_search:check finds: a line for each point as it comes, or, with
 * --json, all of them at the end in one object for a monitoring, with the numbers that the
 * lines only tell in words. An error goes to the error output either way, so that the
 * standard output of --json holds only JSON.
 */
final class CheckReport implements JsonSerializable {
	use ReportsProblems;

	private const OK = 'ok';
	private const WARNING = 'warning';
	private const ERROR = 'error';

	/** @var list<array{level: string, text: string}> */
	private array $messages = [];

	/** Whether the search can show a document, by which the command exits with 0 or 1. */
	public bool $showsDocuments = false;

	public ?string $paperlessVersion = null;
	public ?string $apiVersion = null;

	/** The code of the failure of the test of the connection, such as timeout, null for none. */
	public ?string $failure = null;

	/** Whether Paperless answered the test of the connection. */
	public bool $answers = false;

	public ?string $archiveAccount = null;

	/** How many documents Paperless has, and how many of them have a file, null when unknown. */
	public ?int $documents = null;
	public ?int $withFile = null;

	/** @var ?list<int> the documents without a file, null when Paperless doesn't name its documents */
	public ?array $withoutFile = null;

	/** @var ?list<int> the documents with a file that Paperless doesn't show, null when unknown */
	public ?array $withoutDocument = null;

	/** The moment of the last failed search, while none has worked since. */
	public ?DateTimeImmutable $failingSince = null;

	/**
	 * @param string $url the address of Paperless, '' without a connection
	 */
	public function __construct(
		private readonly OutputInterface $output,
		private readonly bool $json,
		private readonly string $url,
	) {
	}

	public function passed(string $message): void {
		$this->line(self::OK, '<info>✓</info>', $message);
	}

	public function noted(string $message): void {
		$this->line(self::WARNING, '<comment>!</comment>', $message);
	}

	public function failed(string $message): void {
		self::error($this->output, $message);
		$this->found($message);
	}

	/**
	 * An error that the command has shown already, as those that every command names alike.
	 */
	public function found(string $message): void {
		$this->messages[] = ['level' => self::ERROR, 'text' => $message];
	}

	private function line(string $level, string $mark, string $message): void {
		$this->messages[] = ['level' => $level, 'text' => $message];
		if (!$this->json) {
			$this->output->writeln($mark . ' ' . OutputFormatter::escape($message));
		}
	}

	/**
	 * Ends the check: writes the object of --json.
	 */
	public function finish(): void {
		if ($this->json) {
			$this->output->writeln((string)json_encode($this, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public function jsonSerialize(): array {
		return [
			'showsDocuments' => $this->showsDocuments,
			'paperless' => [
				'url' => $this->url,
				'answers' => $this->answers,
				'version' => $this->paperlessVersion,
				'apiVersion' => $this->apiVersion,
				'failure' => $this->failure,
			],
			'archiveAccount' => $this->archiveAccount,
			'documents' => [
				'count' => $this->documents,
				'withFile' => $this->withFile,
				'withoutFile' => $this->withoutFile,
				'withoutDocument' => $this->withoutDocument,
			],
			'searchesFailSince' => $this->failingSince?->format(DATE_ATOM),
			'messages' => $this->messages,
		];
	}
}
