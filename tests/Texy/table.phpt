<?php declare(strict_types=1);

/**
 * Test: Tables
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('advanced table features', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 180;

	Assert::matchFile(
		__DIR__ . '/expected/table.html',
		$texy->toHtml(file_get_contents(__DIR__ . '/sources/table.texy')),
	);
});


test('a column modifier longer than 1000 bytes belongs to its cell only', function () {
	$texy = new Texy\Texy;
	$count = fn(string $title) => substr_count($texy->toHtml("| .($title) a\n| b\n| c .[d]"), $title);
	Assert::same(3, $count(str_repeat('t', 998)));
	Assert::same(1, $count(str_repeat('t', 999)));
});
