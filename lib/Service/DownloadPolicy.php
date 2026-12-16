<?php

declare(strict_types=1);

namespace OCA\ContractManager\Service;

use OCP\Files\Folder;

/** Honours the "hide download" and view-only shares of Files_Sharing, which a plain read of the file would skip. */
class DownloadPolicy {

	private const VIEW_ONLY = 'OCA\\Files_Sharing\\ViewOnly';

	public function allows(Folder $userFolder, string $path): bool {
		if (!class_exists(self::VIEW_ONLY)) {
			return true;
		}

		return (new (self::VIEW_ONLY)($userFolder))->check([$path]);
	}
}
