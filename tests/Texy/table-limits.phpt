<?php declare(strict_types=1);

/**
 * Test: limits of what a short text of a table can add to the document.
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('short rows are evened up by at most 10 000 empty cells', function () {
	$rows = 200;
	$html = processSafely('|' . str_repeat('a|', 101) . "\n" . str_repeat("|b\n", $rows));
	Assert::same(101 + $rows + 10_000 + $rows - 100, substr_count($html, '<td'));
	Assert::same($rows - 100, substr_count($html, 'colspan="100"'));
});


test('the limit applies to each document', function () {
	$texy = new Texy\Texy;
	$text = '|' . str_repeat('a|', 101) . "\n" . str_repeat("|b\n", 100);
	Assert::notContains('colspan', $texy->process($text));
	Assert::notContains('colspan', $texy->process($text));
	Assert::contains('colspan', $texy->process("$text\n\n$text"));
});


test('rows under a cell spanning the rest of the row', function () {
	$html = processSafely('|' . str_repeat('a|', 10_001) . "\n|b\n|c\n|d|^\n|e|f");
	Assert::same(1, substr_count($html, ' colspan="10000" rowspan="2">'));
	Assert::match('%A%<td>e</td>%A%<td>f</td>%A%<td colspan="9999">%A%', $html);
});


test('a column modifier longer than 1000 bytes belongs to its cell only', function () {
	$count = fn(string $title) => substr_count(processSafely("| .($title) a\n| b\n| c .[d]"), $title);
	Assert::same(3, $count(str_repeat('t', 998)));
	Assert::same(1, $count(str_repeat('t', 999)));
});
