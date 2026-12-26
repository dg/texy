<?php declare(strict_types=1);

/**
 * Test: long input takes linear time and stays within the limits of PCRE, also without JIT.
 * @phpIni pcre.jit=0
 */

use Tester\Assert;
use Texy\Helpers;

require __DIR__ . '/../bootstrap.php';


test('a long run of spaces in a line', function () {
	assertLinearTime(fn(int $n) => Helpers::normalize('a' . str_repeat(" \t", $n) . 'a'), 2500);
});


test('a long run of spaces where a modifier may start', function () {
	foreach (['###%sa', '***%sa', '-%sa', "a:%sa\n - b", '/--a%sa', '**a%s.b**', '`a%s.b`', '[a%s.b](c)'] as $text) {
		assertLinearTime(fn(int $n) => processSafely(sprintf($text, str_repeat(' ', $n))), 5000);
	}
});


test('a long run of spaces in a table', function () {
	foreach (['| a%sb', '||%sa', "|a\n|^%sa", "|a\n|a%sa", "|## a%sb\n|c"] as $text) {
		assertLinearTime(fn(int $n) => processSafely(sprintf($text, str_repeat(' ', $n))), 5000);
	}
});


test('a long run of spaces in a definition', function () {
	foreach (['[*a*]: b%sc', '[*a*]: %sb', '[a]: b%sc'] as $text) {
		assertLinearTime(fn(int $n) => (new Texy\Texy)->process(sprintf($text, str_repeat("\u{A0}", $n))), 5000);
	}
});


test('many links, acronyms, directives and comments that never close', function () {
	foreach (['[)%s', '[a%s |](', ':[a%s', 'a%s :[b', '"."(()%s', '{{a} %s', '<!-- > %s'] as $text) {
		[$fragment, $rest] = explode('%s', $text);
		assertLinearTime(fn(int $n) => processSafely(str_repeat($fragment, $n) . $rest), 2500);
	}
});


test('long runs of spaces, digits and markup in typography', function () {
	foreach (["\u{A0}", '1', '</b>'] as $fragment) {
		assertLinearTime(fn(int $n) => processSafely(str_repeat('a', 60) . str_repeat($fragment, $n) . ' b c'), 2500);
	}
});


test('many table separators with no row', function () {
	assertLinearTime(fn(int $n) => processSafely(str_repeat("|---\n", $n)), 1000);
	$texy = new Texy\Texy;
	Assert::same("<p>a</p>\n\n<p>|---</p>\n\n<p>|--- b</p>\n", $texy->process("a\n|---\n|---\nb"));
	Assert::contains('<table>', $texy->process("|---\n|---\nb\n\n|---\n|c"));
});


test('many tabs in a line', function () {
	assertLinearTime(fn(int $n) => processSafely('a' . str_repeat("\tb", $n)), 1000);
	Assert::match('<pre>a       b       cccccccc        d</pre>', (new Texy\Texy)->process("/--\na\tb\tcccccccc\td"));
});


test('long content exhausts no limit', function () {
	foreach (['*', '**', '"', '`', "''", '//'] as $delimiter) {
		Assert::contains('word word', processSafely($delimiter . str_repeat('word ', 10_000) . 'word' . $delimiter));
	}
	Assert::contains("'a'a", processSafely(str_repeat("'a", 20_000)));
	Assert::contains('"a"a', processSafely(str_repeat('"a', 20_000)));
	Assert::match('<pre><code>a</code></pre>', processSafely("/--code\n" . str_repeat("\n", 40_000) . 'a'));
	Assert::same(20_000, substr_count(processSafely("/--\n" . str_repeat("x\n", 20_000) . '\--'), 'x'));
});
