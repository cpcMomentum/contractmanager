<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Api;

use OCA\ContractManager\Api\ContractListQuery;
use OCA\ContractManager\Service\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ContractListQueryTest extends TestCase {

	public function testDefaults(): void {
		$query = ContractListQuery::parse([]);

		$this->assertSame('', $query->search);
		$this->assertNull($query->status);
		$this->assertNull($query->categoryId);
		$this->assertFalse($query->archived);
		$this->assertSame(ContractListQuery::SORT_DEADLINE, $query->sort);
		$this->assertSame(50, $query->limit);
		$this->assertSame(0, $query->offset);
	}

	public function testAllParametersAreRead(): void {
		$query = ContractListQuery::parse([
			'search' => '  telekom ',
			'status' => 'ending_soon',
			'categoryId' => '3',
			'archived' => 'true',
			'sort' => 'name',
			'limit' => '20',
			'offset' => '40',
		]);

		$this->assertSame('telekom', $query->search);
		$this->assertSame('ending_soon', $query->status);
		$this->assertSame(3, $query->categoryId);
		$this->assertTrue($query->archived);
		$this->assertSame('name', $query->sort);
		$this->assertSame(20, $query->limit);
		$this->assertSame(40, $query->offset);
	}

	public function testALimitAboveTheMaximumIsCutWithoutAnError(): void {
		$this->assertSame(200, ContractListQuery::parse(['limit' => '5000'])->limit);
	}

	public function testEmptyValuesCountAsNotSent(): void {
		$query = ContractListQuery::parse(['search' => '', 'status' => '', 'categoryId' => '', 'limit' => '', 'offset' => null]);

		$this->assertSame(50, $query->limit);
		$this->assertNull($query->status);
		$this->assertNull($query->categoryId);
	}

	/** @return array<string, array{0: array<string, mixed>, 1: string}> */
	public static function invalid(): array {
		return [
			'limit zero' => [['limit' => '0'], 'limit'],
			'limit text' => [['limit' => 'many'], 'limit'],
			'offset negative' => [['offset' => '-1'], 'offset'],
			'offset text' => [['offset' => '1.5'], 'offset'],
			'unknown status' => [['status' => 'deleted'], 'status'],
			'unknown sort' => [['sort' => 'cost'], 'sort'],
			'category text' => [['categoryId' => 'abc'], 'categoryId'],
			'category zero' => [['categoryId' => '0'], 'categoryId'],
			'archived text' => [['archived' => 'maybe'], 'archived'],
			'search too long' => [['search' => str_repeat('x', 201)], 'search'],
			'array value' => [['status' => ['active']], 'status'],
			'array search' => [['search' => ['a']], 'search'],
		];
	}

	/** @param array<string, mixed> $params */
	#[DataProvider('invalid')]
	public function testUnreadableValuesNameTheField(array $params, string $field): void {
		try {
			ContractListQuery::parse($params);
			$this->fail('Expected a ValidationException');
		} catch (ValidationException $e) {
			$this->assertArrayHasKey($field, $e->getErrors());
		}
	}

	/** @return array<string, array{0: string, 1: bool}> */
	public static function flags(): array {
		return ['true' => ['true', true], 'one' => ['1', true], 'false' => ['false', false], 'zero' => ['0', false]];
	}

	#[DataProvider('flags')]
	public function testArchivedAcceptsTheCommonSpellings(string $raw, bool $expected): void {
		$this->assertSame($expected, ContractListQuery::parse(['archived' => $raw])->archived);
	}

	public function testDaysForTheDeadlineWindow(): void {
		$this->assertSame(90, ContractListQuery::days([]));
		$this->assertSame(30, ContractListQuery::days(['days' => '30']));
		$this->assertSame(366, ContractListQuery::days(['days' => '9999']));
	}

	public function testDaysRejectsGarbage(): void {
		$this->expectException(ValidationException::class);
		ContractListQuery::days(['days' => '0']);
	}

	public function testOffsetForTheDeadlineList(): void {
		$this->assertSame(0, ContractListQuery::offset([]));
		$this->assertSame(0, ContractListQuery::offset(['offset' => '0']));
		$this->assertSame(200, ContractListQuery::offset(['offset' => '200']));
	}

	/** @dataProvider badOffsets */
	public function testOffsetRejectsGarbage(mixed $raw): void {
		$this->expectException(ValidationException::class);
		ContractListQuery::offset(['offset' => $raw]);
	}

	/** @return array<string, array{mixed}> */
	public static function badOffsets(): array {
		return ['negative' => ['-1'], 'text' => ['abc'], 'fraction' => ['1.5'], 'list' => [[1]]];
	}
}
