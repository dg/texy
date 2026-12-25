<?php declare(strict_types=1);

/**
 * Test: parse - Phrases (inline formatting).
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function process(string $text): string
{
	$texy = new Texy\Texy;
	return $texy->toHtml($text);
}


test('strong phrase', function () {
	Assert::match(
		'<p><strong>bold</strong></p>',
		process('**bold**'),
	);
});


test('emphasis phrase', function () {
	Assert::match(
		'<p><em>italic</em></p>',
		process('//italic//'),
	);
});


test('code phrase', function () {
	Assert::match(
		'<p><code>code</code></p>',
		process('`code`'),
	);
});


test('code phrase with a link', function () {
	$link = '<p><a href="http://a.cz"><code>foo</code></a></p>';
	Assert::match($link, process('`foo`:http://a.cz'));
	Assert::match($link, process('`foo`:[http://a.cz]'));
	Assert::match($link, process("`foo`:[ref]\n\n[ref]: http://a.cz"));
	Assert::match('<p>See <a href="http://a.cz"><code>foo</code></a>.</p>', process('See `foo`:http://a.cz.'));
});


test('code phrase with a link keeps its modifier and its literal content', function () {
	Assert::match(
		'<p><a href="http://a.cz"><code class="bar">foo</code></a></p>',
		process('`foo .[bar]`:http://a.cz'),
	);
	Assert::match(
		'<p><a href="http://a.cz"><code>**a** &lt;b&gt;</code></a></p>',
		process('`**a** <b>`:http://a.cz'),
	);
});


test('whitespace before the modifier of a code phrase is not its content', function () {
	Assert::match(
		'<p><code class="bar">foo</code></p>',
		process("`foo\t .[bar]`"),
	);
	Assert::match(
		'<p><a href="http://a.cz"><code class="bar">foo</code></a></p>',
		process("`foo\t .[bar]`:http://a.cz"),
	);
});


test('a phrase loses its link when links are disabled', function () {
	$texy = new Texy\Texy;
	Texy\Configurator::disableLinks($texy);
	Assert::match(
		'<p><code>foo</code> and <strong>bar</strong></p>',
		$texy->toHtml('`foo`:http://a.cz and **bar**:http://b.cz'),
	);
	Assert::match(
		'<p><span>a</span>, <span class="x">b</span>, c, d and word</p>',
		$texy->toHtml('"a":http://a.cz, "b .[x]":http://b.cz, [c|http://c.cz], [d](http://d.cz) and word:[http://e.cz]'),
	);
	Assert::match( // the attributes of the link go with it
		'<p><span lang="en">a</span> <strong>b</strong></p>',
		$texy->toHtml('"a .{target: _blank; lang: en}":http://a.cz **b .{rel: nofollow}**:http://b.cz'),
	);
});


test('strong+emphasis phrase', function () {
	Assert::match(
		'<p><strong><em>bold italic</em></strong></p>',
		process('***bold italic***'),
	);
});


test('nested phrases', function () {
	Assert::match(
		'<p><strong>bold and <em>italic</em> text</strong></p>',
		process('**bold and //italic// text**'),
	);
});


test('phrase with modifier', function () {
	Assert::match(
		'<p><strong class="highlight">bold</strong></p>',
		process('**bold .[highlight]**'),
	);
});


test('acronym with explanation', function () {
	Assert::match(
		'<p><abbr title="North Atlantic Treaty Organisation">NATO</abbr></p>',
		process('NATO((North Atlantic Treaty Organisation))'),
	);
});


test('the tag of a phrase follows what it means, whatever the notation', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->phraseTags[Texy\Nodes\PhraseType::Emphasis->value] = 'i';
	$texy->htmlOutput->phraseTags[Texy\Nodes\PhraseType::Abbreviation->value] = 'dfn';
	Assert::same(
		'<p><i>a</i> <i>b</i> <dfn title="t">NATO</dfn> <dfn title="u">et al.</dfn></p>',
		trim($texy->toHtml('*a* //b// NATO((t)) "et al."((u))')),
	);

	$phrases = $texy->parse('*a* //b//')->find(Texy\Nodes\PhraseNode::class);
	Assert::same(
		[[Texy\Nodes\PhraseType::Emphasis, Texy\Syntax::EmphasisSingleAsterisk], [Texy\Nodes\PhraseType::Emphasis, Texy\Syntax::Emphasis]],
		array_map(fn($phrase) => [$phrase->type, $phrase->syntax], $phrases),
	);
});


test('quoted acronym', function () {
	Assert::match(
		'<p><abbr title="and others">et al.</abbr></p>',
		process('"et al."((and others))'),
	);
	Assert::match(
		'<p><abbr title="t"><strong>x</strong> y</abbr></p>',
		process('"**x** y"((t))'),
	);
	$texy = new Texy\Texy;
	Assert::same("\"**x** y\"((t))\n", $texy->renderTexy($texy->parse('"**x** y"((t))')));
});


test('paired phrases keep their delimiter guards', function () {
	// a delimiter must not be followed by a space, and // must not open after the : of a scheme
	Assert::match('<p>2 * 3 * 4</p>', process('2 * 3 * 4'));
	Assert::match('<p>see a://b c//</p>', process('see a://b c//'));
});


test('*emphasis* without spaces ends at its first asterisk, one with spaces stands at word boundaries', function () {
	Assert::match(
		'<p>Jakýsi <em>handi</em>cap a pak <em>Ukaž ruce!</em></p>',
		process('Jakýsi *handi*cap a pak *Ukaž ruce!*'),
	);
	Assert::match('<p><em>ANO</em>/<em>NE</em></p>', process('*ANO*/*NE*'));
	Assert::match('<p>a <em>b c</em> d</p>', process("a *b\nc* d"));
	Assert::match('<p>x*a b*y</p>', process('x*a b*y'));
	Assert::match('<p>x *a** b <em>c</em>u.</p>', process('x *a** b *c*u.'));
	Assert::match('<p>text *foo bar*x and the<em>baz</em>here</p>', process('text *foo bar*x and the*baz*here'));
	Assert::match('<p>a <em>b <em>ne</em>konkrétní c</em> d</p>', process('a *b *ne*konkrétní c* d'));
});


test('*emphasis* with spaces stands at punctuation outside ASCII too', function () {
	Assert::match(
		'<p>Text „<em>factory method</em>“ a <em>factory method</em>…</p>',
		process('Text „*factory method*“ a *factory method*…'),
	);
	Assert::match('<p>«<em>a b</em>» ¿<em>a b</em>?</p>', process('«*a b*» ¿*a b*?'));
	Assert::match('<p>役目です。<em>factory method</em>（DI）</p>', process('役目です。*factory method*（DI）'));
});


test('the URL of a markdown link holds balanced parentheses', function () {
	Assert::match(
		'<p>Or <a%A%href="https://en.wikipedia.org/wiki/Class_(computer_programming)#Class_vs._type">implementations</a>?</p>',
		process('Or [implementations](https://en.wikipedia.org/wiki/Class_(computer_programming)#Class_vs._type)?'),
	);
	Assert::match('<p>(<a href="http://x.cz">a</a>)</p>', process('([a](http://x.cz))'));
});


test('asymmetric >>quote<< delimiters', function () {
	Assert::match('<p><q>quoted</q></p>', process('>>quoted<<'));
});


test('deleted phrase and its arrow guard', function () {
	$texy = new Texy\Texy;
	$texy->allowedSyntax[Texy\Syntax::Deleted] = true;
	Assert::match('<p><del>gone</del></p>', trim($texy->toHtml('--gone--')));
	// the guardAfter keeps --> an arrow instead of an unterminated deletion
	Assert::same("<p>a → b <del>c</del></p>\n", $texy->toHtml('a --> b --c--'));
});


test('notexy is escaped once wherever it stands', function () {
	Assert::same("<p>text &lt;c&gt; &amp;amp; text</p>\n", process("text ''<c> &amp;'' text"));
	Assert::same("<p>&lt;c&gt;</p>\n", process("''<c>''"));
	Assert::same("<h1>&lt;path&gt;</h1>\n", process("''<path>''\n--------"));
	Assert::match(
		'%A%<td>&gt;&gt;text&lt;&lt;</td>%A%',
		process("| ''>>text<<'' |"),
	);
});


test('phrases can be extended through the table', function () {
	// the pattern of every paired phrase is generated, so a syntax that is
	// off by default behaves exactly like the built-in ones once enabled
	$texy = new Texy\Texy;
	$texy->allowedSyntax[Texy\Syntax::Superscript] = true;
	$texy->allowedSyntax[Texy\Syntax::Subscript] = true;
	Assert::match('<p>a<sup>b</sup> c<sub>d</sub></p>', trim($texy->toHtml('a^^b^^ c__d__')));
});


test('a long text of delimiters that never close is parsed', function () {
	foreach (['**a ', '//a ', '*a.', '*a', 'a**', '*a b', '*a ', '*a *b*x ', '*a**', '* ', '`a ', "''a "] as $fragment) {
		Assert::noError(fn() => process(str_repeat($fragment, 10_000)));
	}
});


test('a long text of *emphasis* that never closes with spaces takes linear time', function () {
	foreach (['*a ', '*a *b*x ', '*a**'] as $fragment) {
		assertLinearTime(fn(int $n) => process(str_repeat($fragment, $n)), 5_000);
	}
});


test('a phrase of many words is parsed', function () {
	$words = str_repeat('a ', 10_000) . 'a';
	foreach (['"%s"((x))', 'NATO((%s))', '[a|%s]', '[%s](x)', '[a](%s)', '[a](%s(', '[a](%s(a)'] as $phrase) {
		Assert::noError(fn() => process(sprintf($phrase, $words)));
	}
});


test('a long run of spaces in a phrase takes linear time', function () {
	foreach (['**a%sb', '`a%sb', '"a%sb"((x))', '[a|a%sb', '[a%sb'] as $phrase) {
		assertLinearTime(fn(int $n) => process(sprintf($phrase, str_repeat(' ', $n))), 50_000);
	}
});


test('a long link of a phrase is parsed', function () {
	foreach (['a.', '(a)', '//a//:'] as $fragment) {
		Assert::noError(fn() => process('"a":http://a.cz/' . str_repeat($fragment, 10_000)));
	}
	foreach (['(', '(a', '(a)', '(a,', ')'] as $fragment) {
		Assert::noError(fn() => process('[a](http://a.cz/' . str_repeat($fragment, 10_000) . ')'));
	}
});


test('a modifier of a phrase stands behind spaces, also mixed with tabs', function () {
	foreach ([' ', '   ', " \t ", "\t \t", "\t\t  \t"] as $spaces) {
		Assert::same("<p><em title=\"t\">a</em></p>\n", process("//a$spaces.(t)//"));
	}
});
