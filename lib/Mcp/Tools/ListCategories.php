<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Mcp\Tools;

use OCA\ContractManager\Db\Category;
use OCA\ContractManager\Mcp\Core\AuthenticatedCaller;
use OCA\ContractManager\Mcp\Core\Tool;
use OCA\ContractManager\Mcp\Core\ToolResult;
use OCA\ContractManager\Service\CategoryService;

class ListCategories implements Tool {

	public function __construct(
		private CategoryService $categories,
	) {
	}

	public function name(): string {
		return 'list_categories';
	}

	public function title(): string {
		return 'List categories';
	}

	public function description(): string {
		return 'Lists the contract categories (id and name) in their display order. Use the id as category_id.';
	}

	public function inputSchema(): array {
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
	}

	public function annotations(): array {
		return ['readOnlyHint' => true];
	}

	public function call(AuthenticatedCaller $caller, array $arguments): ToolResult {
		return ToolResult::ok(['categories' => array_map(
			static fn (Category $category): array => ['id' => (int)$category->getId(), 'name' => $category->getName()],
			array_values($this->categories->findAll()),
		)]);
	}
}
