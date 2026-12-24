<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use DateTime;
use OCA\ContractManager\Service\ReportCsvWriter;
use OCA\ContractManager\Service\ReportFormatter;
use OCA\ContractManager\Service\ReportPdfWriter;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use OCA\ContractManager\Vendor\Smalot\PdfParser\Parser;

class ReportWritersTest extends TestCase {

	private function formatter(string $language = 'de'): ReportFormatter {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(fn (string $text, array $params = []): string => vsprintf($text, $params));
		$l->method('l')->willReturnCallback(fn (string $type, DateTime $date): string => $date->format('d.m.Y'));
		$l->method('getLocaleCode')->willReturn($language);
		return new ReportFormatter($l);
	}

	/** @return array<string, mixed> */
	private static function sheet(int $rows): array {
		$list = [];
		for ($i = 1; $i <= $rows; $i++) {
			$list[] = [
				'name' => 'Vertrag Nr. ' . $i . ' für Büro',
				'vendor' => 'Müller & Söhne',
				'contact' => ['Hauptstraße ' . $i . "\n12345 Großstadt", '+49 30 1234567', '=HYPERLINK("x")'],
				'runsUntil' => new DateTime('2027-06-30'),
				'deadline' => null,
				'status' => 'active',
				'costInterval' => 'monthly',
				'cost' => 1234.5,
				'currency' => 'EUR',
				'amountType' => 'netto',
			];
		}
		return ['today' => new DateTime('2026-11-18'), 'groups' => [['category' => 'Software', 'rows' => $list]]];
	}

	public function testCsvOpensInExcel(): void {
		$csv = (new ReportCsvWriter($this->formatter()))->contracts(self::sheet(1));

		$this->assertStringStartsWith("\u{FEFF}Kategorie;Vertrag;Vertragspartner;", $csv);
		$this->assertStringContainsString('Software;"Vertrag Nr. 1 für Büro";"Müller & Söhne";', $csv);
		$this->assertStringContainsString(';1234,50;EUR;Netto', $csv);
		$this->assertStringContainsString("\"Hauptstraße 1\r\n12345 Großstadt\r\n+49 30 1234567\r\n=HYPERLINK(\"\"x\"\")\"", $csv);
		$this->assertStringEndsWith("\r\n", $csv);
	}

	public function testCsvDefusesFormulaCellsButKeepsNumbers(): void {
		$sheet = self::sheet(1);
		$sheet['groups'][0]['rows'][0]['name'] = '=1+1';
		$sheet['groups'][0]['rows'][0]['cost'] = -5.0;

		$csv = (new ReportCsvWriter($this->formatter()))->contracts($sheet);

		$this->assertStringContainsString(";'=1+1;", $csv);
		$this->assertStringContainsString(';-5,00;', $csv);
	}

	public function testEnglishUsesDecimalPoint(): void {
		$this->assertSame('1,234.50', $this->formatter('en')->number(1234.5));
		$this->assertSame('1.234,50', $this->formatter('de')->number(1234.5));
		$this->assertSame('1234,50', $this->formatter('de')->number(1234.5, false));
	}

	public function testPdfRepeatsTheHeaderAndNeverSplitsARow(): void {
		$pdf = (new ReportPdfWriter($this->formatter()))->contracts(self::sheet(60));

		$this->assertStringStartsWith('%PDF', $pdf);
		$pages = (new Parser())->parseContent($pdf)->getPages();
		$this->assertGreaterThan(2, count($pages));
		$seen = [];
		foreach ($pages as $index => $page) {
			$text = $page->getText();
			$this->assertStringContainsString('Vertragspartner', $text, 'header on page ' . ($index + 1));
			$this->assertStringContainsString('Seite ' . ($index + 1) . ' von ' . count($pages), $text);
			preg_match_all('/Hauptstraße (\d+)/u', $text, $street);
			preg_match_all('/Vertrag Nr\. (\d+) für Büro/u', $text, $name);
			$this->assertSame($name[1], $street[1], 'a row is split on page ' . ($index + 1));
			$seen = array_merge($seen, $name[1]);
		}
		$this->assertSame(array_map('strval', range(1, 60)), $seen);
	}

	/** @return array<string, mixed> */
	private static function costsWithIncome(): array {
		$sum = ['label' => null, 'currency' => 'EUR', 'amountType' => 'netto', 'count' => 2, 'costs' => 100.0, 'income' => 130.0, 'monthly' => -30.0, 'yearly' => -360.0];
		return [
			'today' => new DateTime('2026-11-18'),
			'hasIncome' => true,
			'byCategory' => [$sum + ['label' => 'Miete']],
			'byVendor' => [],
			'totals' => [$sum],
			'irregular' => [['name' => 'Verkauf', 'vendor' => 'K', 'category' => null, 'costInterval' => 'one_time', 'cost' => -500.0, 'currency' => 'EUR', 'amountType' => 'netto']],
		];
	}

	public function testPdfShowsIncomeAndBalanceColumnsWhenThereIsIncome(): void {
		$text = (new Parser())->parseContent((new ReportPdfWriter($this->formatter()))->costs(self::costsWithIncome()))->getText();

		$this->assertStringContainsString('Einnahmen', $text);
		$this->assertStringContainsString('Saldo', $text);
		$this->assertStringContainsString('130,00', $text);
		$this->assertStringContainsString('-30,00 EUR', $text);
		$this->assertMatchesRegularExpression('/500,00 EUR Netto\s+\(Einnahme\)/u', $text);
	}

	public function testPdfWithoutIncomeHasNoIncomeColumns(): void {
		$report = self::costsWithIncome();
		$report['hasIncome'] = false;
		$report['irregular'] = [];
		foreach (['byCategory', 'totals'] as $key) {
			$report[$key][0] = array_merge($report[$key][0], ['income' => 0.0, 'monthly' => 100.0, 'yearly' => 1200.0]);
		}

		$text = (new Parser())->parseContent((new ReportPdfWriter($this->formatter()))->costs($report))->getText();

		$this->assertStringNotContainsString('Saldo', $text);
		$this->assertStringNotContainsString('Einnahme', $text);
	}

	public function testCsvAddsIncomeColumnsWhenThereIsIncome(): void {
		$csv = (new ReportCsvWriter($this->formatter()))->costs(self::costsWithIncome());
		$lines = explode("\r\n", $csv);

		$this->assertStringContainsString('"Kosten monatlich";"Einnahmen monatlich";"Saldo monatlich";"Saldo jährlich"', $lines[0]);
		$this->assertStringContainsString(';100,00;130,00;-30,00;-360,00;', $csv);
	}

	public function testCsvWithoutIncomeKeepsItsColumns(): void {
		$report = self::costsWithIncome();
		$report['hasIncome'] = false;

		$header = explode("\r\n", (new ReportCsvWriter($this->formatter()))->costs($report))[0];

		$this->assertStringNotContainsString('Saldo', $header);
		$this->assertStringContainsString('Monatlich;Jährlich', $header);
	}

	public function testPdfWritesAllReportsWithoutData(): void {
		$writer = new ReportPdfWriter($this->formatter());
		$today = new DateTime('2026-11-18');

		$costs = $writer->costs(['today' => $today, 'hasIncome' => false, 'byCategory' => [], 'byVendor' => [], 'totals' => [], 'irregular' => []]);
		$deadlines = $writer->deadlines(['today' => $today, 'until' => new DateTime('2027-02-18'), 'months' => 3, 'rows' => []]);

		$this->assertStringContainsString('Keine Einträge.', (new Parser())->parseContent($costs)->getText());
		$this->assertStringContainsString('18.11.2026 bis 18.02.2027', (new Parser())->parseContent($deadlines)->getText());
		$this->assertStringContainsString('Stand: 18.11.2026', (new Parser())->parseContent($deadlines)->getText());
	}

	public function testEmptyCellsKeepTheirBottomLine(): void {
		$rows = [];
		for ($i = 1; $i <= 5; $i++) {
			$rows[] = ['deadline' => new DateTime('2026-12-01'), 'renews' => null, 'renewalPeriod' => null,
				'name' => 'Vertrag ' . $i, 'vendor' => 'Partner', 'cost' => null, 'currency' => 'EUR', 'amountType' => 'netto', 'costInterval' => 'monthly'];
		}
		$pdf = (new ReportPdfWriter($this->formatter()))->deadlines(['today' => new DateTime('2026-11-18'), 'until' => new DateTime('2027-02-18'), 'months' => 3, 'rows' => $rows]);

		$this->assertCount(6, $this->bottomLines($pdf, 10 + 30, 34));
		$this->assertCount(6, $this->bottomLines($pdf, 10 + 30 + 34 + 30 + 70 + 63, 50));
	}

	public function testFooterShowsLocalizedPageNumbers(): void {
		$pages = (new Parser())->parseContent((new ReportPdfWriter($this->formatter()))->contracts(self::sheet(60)))->getPages();
		$this->assertGreaterThan(1, count($pages));
		foreach ($pages as $i => $page) {
			$this->assertStringContainsString('Seite ' . ($i + 1) . ' von ' . count($pages), $page->getText());
		}
	}

	/** @return list<float> y positions of horizontal lines spanning exactly one column */
	private function bottomLines(string $pdf, float $xMm, float $widthMm): array {
		$left = round($xMm * 72 / 25.4, 1);
		$right = round(($xMm + $widthMm) * 72 / 25.4, 1);
		$n = '(-?[\d.]+)';
		preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
		$found = [];
		foreach ($streams[1] as $stream) {
			$content = @gzuncompress($stream) ?: $stream;
			preg_match_all("/$n $n m\\s+$n $n l\\b/", $content, $lines, PREG_SET_ORDER);
			foreach ($lines as $line) {
				$from = min((float)$line[1], (float)$line[3]);
				$to = max((float)$line[1], (float)$line[3]);
				if (abs((float)$line[2] - (float)$line[4]) < 0.01 && abs($from - $left) <= 0.2 && abs($to - $right) <= 0.2) {
					$found[] = (float)$line[2];
				}
			}
		}
		return $found;
	}
}
