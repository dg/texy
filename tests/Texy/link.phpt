<?php declare(strict_types=1);

/**
 * Test: Link module features
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


// =============================================================================
// nofollow
// =============================================================================

test('link forceNoFollow', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->linkNoFollow = true;
	Assert::match(
		'<p><a href="https://example.com" rel="nofollow">https://example.com</a></p>
',
		$texy->toHtml('https://example.com'),
	);
});


test('link forceNoFollow does not affect relative URLs', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->linkNoFollow = true;
	$texy->allowedSyntax[Texy\Syntax::LinkReference] = true;
	// Relative URL should not get nofollow
	Assert::match(
		'<p><a href="/local/page">test</a></p>
',
		$texy->toHtml("[test]\n\n[test]: /local/page"),
	);
});


test('nofollow is added to the rel the author gave', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->linkNoFollow = true;
	Assert::match(
		'<p><a rel="noopener nofollow" href="https://example.com">web</a> <a
href="https://example.com" rel="noopener nofollow">tag</a> <a
href="https://example.com" rel="nofollow">class</a></p>',
		$texy->toHtml('"web .{rel: noopener}":https://example.com <a href="https://example.com" rel="noopener">tag</a> "class .[nofollow]":https://example.com'),
	);
});


// =============================================================================
// URL shortening
// =============================================================================

test('url shortening', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 500; // disable line wrapping for this test
	// Long path should be shortened (keeps last 12 chars of path)
	// For non-www URLs, scheme is kept
	Assert::match(
		'<p><a href="https://example.com/very/long/path/to/some/page.html">https://example.com/…me/page.html</a></p>
',
		$texy->toHtml('https://example.com/very/long/path/to/some/page.html'),
	);
});


test('url shortening disabled', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->shortenUrls = false;
	$texy->htmlOutput->lineWrap = 500;
	Assert::match(
		'<p><a href="https://example.com/very/long/path/to/some/page.html">https://example.com/very/long/path/to/some/page.html</a></p>
',
		$texy->toHtml('https://example.com/very/long/path/to/some/page.html'),
	);
});


test('url shortening short path', function () {
	$texy = new Texy\Texy;
	// Short path should not be shortened, scheme is kept for non-www
	Assert::match(
		'<p><a href="https://example.com/page">https://example.com/page</a></p>
',
		$texy->toHtml('https://example.com/page'),
	);
});


test('url shortening with query', function () {
	$texy = new Texy\Texy;
	// Long query should be shortened to ?…, scheme kept for non-www
	Assert::match(
		'<p><a href="https://example.com/?query=long">https://example.com/?…</a></p>
',
		$texy->toHtml('https://example.com/?query=long'),
	);
});


test('url shortening www prefix', function () {
	$texy = new Texy\Texy;
	Assert::match(
		'<p><a href="http://www.example.com/page">www.example.com/page</a></p>
',
		$texy->toHtml('www.example.com/page'),
	);
});


test('soft hyphens in the source are stripped from text and link targets', function () {
	$texy = new Texy\Texy;
	Assert::match(
		"<p>slovo <a href=\"https://example.com/path\">text</a></p>\n",
		$texy->toHtml("slo\u{AD}vo \"text\":https://exam\u{AD}ple.com/pa\u{AD}th"),
	);
});


test('&shy; written in text survives as a soft hyphen', function () {
	$texy = new Texy\Texy;
	Assert::match(
		"<p>slo\u{AD}vo</p>\n",
		$texy->toHtml('slo&shy;vo'),
	);
});


test('entities in link targets are decoded once', function () {
	$texy = new Texy\Texy;
	Assert::same('<p><a href="http://a.cz/?a=1&amp;b=2">x</a></p>', trim($texy->toHtml('"x":http://a.cz/?a=1&amp;b=2')));
	Assert::same('<p><a href="http://a.cz/?a=1&amp;b=2">x</a></p>', trim($texy->toHtml("\"x\":[r]\n\n[r]: http://a.cz/?a=1&amp;b=2")));
	Assert::same('<p><a href="http://a.cz/?a=1&amp;b=2">http://a.cz/?…</a></p>', trim($texy->toHtml('http://a.cz/?a=1&amp;b=2')));
	Assert::same('<p>x <img src="a.png?x=1&amp;y=2" alt=""></p>', trim($texy->toHtml('x [* a.png?x=1&amp;y=2 *]')));
});


test('a URL takes the parentheses it opens, not the one around the link', function () {
	$texy = new Texy\Texy;
	Assert::same(
		'<p><a href="https://cs.wikipedia.org/wiki/Texy_(software)">Texy</a>.</p>',
		trim($texy->toHtml('"Texy":https://cs.wikipedia.org/wiki/Texy_(software).')),
	);
	Assert::same('<p>(viz <a href="https://example.com/x">web</a>)</p>', trim($texy->toHtml('(viz "web":https://example.com/x)')));

	Texy\Configurator::safeMode($texy);
	Assert::same('<p>klikni</p>', trim($texy->toHtml('"klikni":javascript:alert(1)')));
});


test('a URL ends before a space or an invisible char of any kind', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 0;
	Assert::same(
		"<p><a href=\"https://open.spotify.com/episode/2RSuB6b5\">podcastu</a>\u{200B}.</p>",
		trim($texy->toHtml("\"podcastu\":https://open.spotify.com/episode/2RSuB6b5\u{200B}.")),
	);
	Assert::same(
		"<p><a href=\"https://nette.org/\">web</a>\u{A0}a dál</p>",
		trim($texy->toHtml("\"web\":https://nette.org/\u{A0}a dál")),
	);
	Assert::same(
		'<p><a href="https://www.google.com/search?q=&quot;nejkratší+vesmír&quot;">fráze</a>, dál</p>',
		trim($texy->toHtml('"fráze":https://www.google.com/search?q="nejkratší+vesmír", dál')),
	);
	foreach (['"', "\u{200B}", "\u{A0}", '"a'] as $fragment) {
		Assert::noError(fn() => $texy->toHtml('"a":http://a.cz/' . str_repeat($fragment, 10_000)));
	}
});


test('an autolink takes the parentheses it opens, not a trailing question mark', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 0;
	Assert::same(
		'<p>viz <a href="http://a.cz/Texy_(software)">http://a.cz/Texy_(software)</a>.</p>',
		trim($texy->toHtml('viz http://a.cz/Texy_(software).')),
	);
	Assert::same('<p>(viz <a href="http://a.cz/x">http://a.cz/x</a>)</p>', trim($texy->toHtml('(viz http://a.cz/x)')));
	Assert::same('<p>Je to <a href="http://a.cz/">http://a.cz/</a>?</p>', trim($texy->toHtml('Je to http://a.cz/?')));
	Assert::same('<p>www.ab a http://ab</p>', trim($texy->toHtml('www.ab a http://ab')));
	Assert::noError(fn() => $texy->toHtml('http://a.cz/' . str_repeat(',.', 5000) . str_repeat('(', 5000)));
});


test('autolinks right after an HTML tag, an e-mail inside a link is obfuscated text', function () {
	$texy = new Texy\Texy;
	Assert::same('<p><b><a href="http://x.cz">http://x.cz</a></b></p>', trim($texy->toHtml('<b>http://x.cz</b>')));
	Assert::same('<p><b><a href="mailto:c&#64;x.cz">c&#64;<!-- -->x.cz</a></b></p>', trim($texy->toHtml('<b>c@x.cz</b>')));
	Assert::same('<p><a href="mailto:a&#64;x.cz">a&#64;<!-- -->x.cz</a></p>', trim($texy->toHtml('<a href="mailto:a@x.cz">a@x.cz</a>')));
});


test('soft hyphens are stripped from email autolinks', function () {
	$texy = new Texy\Texy;
	Assert::match(
		"<p><a href=\"mailto:info&#64;example.com\">info&#64;<!-- -->example.com</a></p>\n",
		$texy->toHtml("in\u{AD}fo@exam\u{AD}ple.com"),
	);
});


test('a link target in brackets has up to 1000 chars, so many unclosed ones take linear time', function () {
	$texy = new Texy\Texy;
	$ref = str_repeat('a', 1_000);
	Assert::contains("href=\"$ref\"", $texy->toHtml("\"text\":[$ref]"));
	Assert::notContains('href', $texy->toHtml("\"text\":[{$ref}a]"));
	assertLinearTime(fn(int $n) => $texy->toHtml(str_repeat('"a":[b ', $n)), 10_000);
});
