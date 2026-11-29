<?php declare(strict_types=1);

/**
 * Test: Headings.
 * @phpExtension intl
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('heading syntax', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 180;

	Assert::matchFile(
		__DIR__ . '/expected/heading.html',
		$texy->toHtml(file_get_contents(__DIR__ . '/sources/heading.texy')),
	);
});


test('headings with generated IDs', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 180;
	$texy->config->headingIds = true;
	$texy->allowedSyntax[Texy\Syntax::DelimitedTexySource] = true;

	Assert::matchFile(
		__DIR__ . '/expected/heading-toc.html',
		$texy->toHtml(file_get_contents(__DIR__ . '/sources/heading-toc.texy')),
	);
});


test('long run without whitespace is transliterated by pieces', function () {
	Assert::same(str_repeat('o', 100_000), Texy\Helpers::webalize(str_repeat("\u{3A9}", 100_000))); // Ω
	Assert::same(str_repeat('athena', 500), Texy\Helpers::webalize(str_repeat("\u{391}\u{3B8}\u{3AE}\u{3BD}\u{3B1}", 500))); // Αθήνα
	Assert::same('x' . str_repeat('ris', 500), Texy\Helpers::webalize('x' . str_repeat("r\u{30C}i\u{301}s\u{30C}", 500))); // piece never ends inside a combining sequence
	Assert::same('e', Texy\Helpers::webalize('e' . str_repeat("\u{301}", 100_000)));
});
