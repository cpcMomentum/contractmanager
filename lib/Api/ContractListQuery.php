<?php

declare(strict_types=1);

namespace OCA\ContractManager\Api;

use OCA\ContractManager\Service\ValidationException;

/** The query of GET /api/v1/contracts, read from raw request parameters. */
final class ContractListQuery {

	public const SORT_DEADLINE = 'deadline';
	public const SORT_NAME = 'name';
	public const SORT_END_DATE = 'endDate';
	public const SORTS = [self::SORT_DEADLINE, self::SORT_NAME, self::SORT_END_DATE];

	public const STATUSES = ['active', 'planned', 'ending_soon', 'ending', 'cancelled', 'ended'];

	public const DEFAULT_LIMIT = 50;
	public const MAX_LIMIT = 200;
	public const DEFAULT_DAYS = 90;
	public const MAX_DAYS = 366;
	public const MAX_SEARCH_LENGTH = 200;

	private function __construct(
		public readonly string $search,
		public readonly ?string $status,
		public readonly ?int $categoryId,
		public readonly bool $archived,
		public readonly string $sort,
		public readonly int $limit,
		public readonly int $offset,
	) {
	}

	/**
	 * @param array<string, mixed> $params
	 * @throws ValidationException
	 */
	public static function parse(array $params): self {
		$errors = [];
		$read = static function (string $name, callable $parse, mixed $default) use ($params, &$errors): mixed {
			$raw = $params[$name] ?? null;
			if ($raw === null || $raw === '') {
				return $default;
			}
			$value = is_string($raw) || is_int($raw) ? $parse((string)$raw) : null;
			if ($value === null) {
				$errors[$name] = 'invalid';
				return $default;
			}
			return $value;
		};

		$search = $read('search', static fn (string $v): ?string => mb_strlen(trim($v)) > self::MAX_SEARCH_LENGTH ? null : trim($v), '');
		$status = $read('status', static fn (string $v): ?string => in_array($v, self::STATUSES, true) ? $v : null, null);
		$categoryId = $read('categoryId', static fn (string $v): ?int => self::positiveInt($v), null);
		$archived = $read('archived', static fn (string $v): ?bool => match ($v) {
			'true', '1' => true,
			'false', '0' => false,
			default => null,
		}, false);
		$sort = $read('sort', static fn (string $v): ?string => in_array($v, self::SORTS, true) ? $v : null, self::SORT_DEADLINE);
		$limit = $read('limit', static fn (string $v): ?int => ($n = self::positiveInt($v)) === null ? null : min($n, self::MAX_LIMIT), self::DEFAULT_LIMIT);
		$offset = $read('offset', static fn (string $v): ?int => preg_match('/^\d{1,9}$/', $v) === 1 ? (int)$v : null, 0);

		if ($errors !== []) {
			throw new ValidationException($errors);
		}

		return new self($search, $status, $categoryId, $archived, $sort, $limit, $offset);
	}

	/**
	 * @param array<string, mixed> $params
	 * @throws ValidationException
	 */
	public static function days(array $params): int {
		return self::bounded($params, 'days', self::DEFAULT_DAYS, self::MAX_DAYS);
	}

	/**
	 * @param array<string, mixed> $params
	 * @throws ValidationException
	 */
	public static function limit(array $params): int {
		return self::bounded($params, 'limit', self::DEFAULT_LIMIT, self::MAX_LIMIT);
	}

	/**
	 * @param array<string, mixed> $params
	 * @throws ValidationException
	 */
	public static function offset(array $params): int {
		$raw = $params['offset'] ?? null;
		if ($raw === null || $raw === '') {
			return 0;
		}
		$value = is_string($raw) || is_int($raw) ? (string)$raw : '';
		if (preg_match('/^\d{1,9}$/', $value) !== 1) {
			throw new ValidationException(['offset' => 'invalid']);
		}

		return (int)$value;
	}

	/** @param array<string, mixed> $params */
	private static function bounded(array $params, string $name, int $default, int $max): int {
		$raw = $params[$name] ?? null;
		if ($raw === null || $raw === '') {
			return $default;
		}
		$value = is_string($raw) || is_int($raw) ? self::positiveInt((string)$raw) : null;
		if ($value === null) {
			throw new ValidationException([$name => 'invalid']);
		}
		return min($value, $max);
	}

	private static function positiveInt(string $value): ?int {
		return preg_match('/^\d{1,9}$/', $value) === 1 && (int)$value > 0 ? (int)$value : null;
	}
}
