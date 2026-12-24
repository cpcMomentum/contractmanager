<?php

declare(strict_types=1);

namespace OCA\ContractManager\Service;

use OCP\Files\File;
use OCP\Files\Storage\ISharedStorage;

/** Honours shares without download permission, which a plain read of the file would skip. */
class DownloadPolicy {

	public function allows(File $file): bool {
		$storage = $file->getStorage();
		if (!$storage->instanceOfStorage(ISharedStorage::class)) {
			return true;
		}

		/** @var ISharedStorage $storage */
		return $storage->getShare()->getAttributes()?->getAttribute('permissions', 'download') !== false;
	}
}
