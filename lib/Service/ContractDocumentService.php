<?php

declare(strict_types=1);

namespace OCA\ContractManager\Service;

use OCA\ContractManager\Db\Contract;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;

/**
 * The main document of a contract as a client can use it.
 *
 * The stored value is either a web link or a path in the Files of whoever picked it.
 * A path is only ever resolved in the files of the requesting user, so Nextcloud's own
 * sharing rules decide what that user gets.
 */
class ContractDocumentService {

	private const SCHEME = '#^[a-z][a-z0-9+.-]*:#i';

	public function __construct(
		private IRootFolder $rootFolder,
	) {
	}

	/** @return array<string, mixed> */
	public function describe(Contract $contract, string $userId): array {
		$value = trim((string)$contract->getMainDocument());
		if ($value === '') {
			return ['type' => 'none'];
		}

		if (preg_match('#^https?://#i', $value) === 1) {
			return filter_var($value, FILTER_VALIDATE_URL) === false
				? ['type' => 'unavailable', 'name' => $value]
				: ['type' => 'url', 'url' => $value];
		}

		$file = preg_match(self::SCHEME, $value) === 1 ? null : $this->resolve($value, $userId);
		if ($file === null) {
			return ['type' => 'unavailable', 'name' => basename(str_replace('\\', '/', $value))];
		}

		return [
			'type' => 'file',
			'name' => $file->getName(),
			'mimeType' => $file->getMimeType(),
			'size' => $file->getSize(),
			'fileId' => $file->getId(),
		];
	}

	/** The file behind the contract's path document, or null for links, missing files and files the user cannot read. */
	public function open(Contract $contract, string $userId): ?File {
		$value = trim((string)$contract->getMainDocument());
		if ($value === '' || preg_match(self::SCHEME, $value) === 1) {
			return null;
		}

		return $this->resolve($value, $userId);
	}

	private function resolve(string $path, string $userId): ?File {
		if (str_contains($path, "\0") || in_array('..', explode('/', str_replace('\\', '/', $path)), true)) {
			return null;
		}

		try {
			$node = $this->rootFolder->getUserFolder($userId)->get(ltrim($path, '/'));
		} catch (NotFoundException|NotPermittedException) {
			return null;
		}

		return $node instanceof File && $node->isReadable() ? $node : null;
	}
}
