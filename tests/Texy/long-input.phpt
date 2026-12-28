<?php declare(strict_types=1);

/**
 * Test: long input takes linear time and stays within the limits of PCRE, also without JIT.
 * @phpIni pcre.jit=0
 */

use Tester\Assert;
use Texy\{Config, Nodes, Texy};
use Texy\Typography\Typographer;

require __DIR__ . '/../bootstrap.php';


test('a long run of spaces in a line', function () {
	assertLinearTime(fn(int $n) => Texy::normalize('a' . str_repeat(" \t", $n) . 'a'), 2_500);
});


test('a long run of spaces where a modifier may start', function () {
	foreach (['###%sa', '***%sa', '-%sa', "a:%sa\n - b", '/--a%sa', '**a%s.b**', '`a%s.b`', '[a%s.b](c)'] as $text) {
		assertLinearTime(fn(int $n) => new Texy()->toHtml(sprintf($text, str_repeat(' ', $n))), 10_000);
	}
});


test('a long run of spaces in a table', function () {
	foreach (['| a%sb', '||%sa', "|a\n|^%sa", "|a\n|a%sa", "|## a%sb\n|c"] as $text) {
		assertLinearTime(fn(int $n) => new Texy()->toHtml(sprintf($text, str_repeat(' ', $n))), 10_000);
	}
});


test('a long run of closing chars inside a table caption', function () {
	assertLinearTime(fn(int $n) => new Texy()->toHtml('|## a' . str_repeat('#', $n) . "b\n|c"), 10_000);
});


test('a long run of spaces in a definition', function () {
	foreach (['[*a*]: b%sc', '[*a*]: %sb', '[a]: b%sc'] as $text) {
		assertLinearTime(fn(int $n) => new Texy()->toHtml(sprintf($text, str_repeat(' ', $n))), 10_000);
	}
});


test('unclosed titles of modifiers are parsed', function () {
	foreach (['### %s', "- a %s\n- a", '| %s', "a %s\n***", '/--code %s'] as $text) {
		Assert::noError(fn() => new Texy()->toHtml(sprintf($text, str_repeat('.( ', 2_000))));
	}
});


test('many links and acronyms that never close', function () {
	foreach (['[)%s', '[a%s |](', ':[a%s', 'a%s :[b', '"."(()%s'] as $text) {
		[$fragment, $rest] = explode('%s', $text);
		assertLinearTime(fn(int $n) => new Texy()->toHtml(str_repeat($fragment, $n) . $rest), 10_000);
	}
});


test('many directives and HTML comments that never close', function () {
	foreach (['{{}', '{{a} ', '<!-- > '] as $fragment) {
		assertLinearTime(fn(int $n) => new Texy()->toHtml(str_repeat($fragment, $n)), 5_000);
	}
});


test('long runs of spaces and digits in typography', function () {
	foreach (["\u{A0}", ' ', "\n", '1'] as $char) {
		assertLinearTime(fn(int $n) => new Texy()->applyTypography(str_repeat('a', 60) . str_repeat($char, $n) . ' b c'), 10_000);
	}
});


test('many blank lines at the start of a block', function () {
	assertLinearTime(fn(int $n) => new Texy()->toHtml("/--code\n" . str_repeat("\n", $n) . "a\n\\--"), 20_000);
});


test('many blocks divided by blank lines', function () {
	assertLinearTime(fn(int $n) => new Texy()->parse(str_repeat("***\n\n", $n)), 10_000);
});


test('a long run of markup in typography', function () {
	$typographer = new Typographer(new Config);
	assertLinearTime(fn(int $n) => $typographer->correct(str_repeat('a', 60) . ' ' . str_repeat("\x17", $n) . 'abcdefghij'), 10_000);
});


test('a cell spanning many rows', function () {
	assertLinearTime(fn(int $n) => new Texy()->parse("|a\n" . str_repeat("|^\n", $n)), 20_000);
});


test('many table separators with no row or in front of one', function () {
	foreach (['', '|a', "|## a\n"] as $row) {
		assertLinearTime(fn(int $n) => new Texy()->parse(str_repeat("|---\n", $n) . $row), 1_000);
	}
});


test('a text written nowhere and full of syntax is printed as Texy', function () {
	$print = fn(string $text) => new Texy()->renderTexy(new Nodes\DocumentNode(new Nodes\ContentNode([
		new Nodes\ParagraphNode(new Nodes\ContentNode([new Nodes\TextNode($text)])),
	])));
	foreach (['"a":b ', '//a// ', '`a` ', '<b>', '&amp; '] as $fragment) {
		assertLinearTime(fn(int $n) => $print(str_repeat($fragment, $n)), 300);
	}

	assertLinearTime(fn(int $n) => $print(str_repeat('a', $n) . '((b))'), 5_000);
});
