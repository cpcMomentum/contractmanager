<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Service\WerkPlusLinks;
use PHPUnit\Framework\TestCase;

class WerkPlusLinksTest extends TestCase {

	public function testAddressesFollowAppLinksV1(): void {
		$this->assertSame([
			'buy' => 'https://werkwolke.de/preis?app=vertragswerk',
			'features' => 'https://werkwolke.de/funktionen#vertragswerk',
			'trial' => 'https://werkwolke.de/testen?app=vertragswerk',
		], WerkPlusLinks::all());
	}

	public function testSourceAddressCarriesOnlyAppAndVersion(): void {
		$url = WerkPlusLinks::source('1.18.0-beta.1');
		$this->assertStringStartsWith('https://werkwolke.de/quellcode?', $url);
		parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
		$this->assertSame(['app' => 'vertragswerk', 'version' => '1.18.0-beta.1'], $query);
	}

	public function testPageLinksAddTheSourceAddressToTheV1Addresses(): void {
		$this->assertSame(
			WerkPlusLinks::all() + ['source' => 'https://werkwolke.de/quellcode?app=vertragswerk&version=1.18.0'],
			WerkPlusLinks::forPage('1.18.0'),
		);
	}
}
