<?php declare(strict_types=1);

/**
 * Test: Modifiers
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('a modifier built in code equals the parsed one', function () {
	Assert::equal(
		Texy\Modifier::parse('[gallery #top]'),
		new Texy\Modifier(id: 'top', classes: ['gallery' => true]),
	);
	Assert::same(['a' => true, 'b' => true], new Texy\Modifier(classes: ['a', 'b'])->classes);
});


test('disabled classes and styles', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 0;
	$texy->htmlPolicy->allowedClasses = false;
	$texy->htmlPolicy->allowedStyles = false;

	Assert::match(
		'<p>This <strong>text is formatted</strong> with <em>style</em> modifiers.</p>',
		$texy->toHtml('This **text is formatted .{color:red; background: gray;}** with *style .{font-weight: bold}* modifiers.'),
	);

	Assert::match(
		'<p>And this <span>text has defined</span> class and id names.</p>',
		$texy->toHtml('And this "text has defined .[one two #id]" class and id names.'),
	);
});


test('filtered classes and styles', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 0;
	$texy->htmlPolicy->allowedClasses = ['one', '#id'];
	$texy->htmlPolicy->allowedStyles = ['color'];

	Assert::match(
		'<p>This <strong style="color:red">text is formatted</strong> with <em>style</em> modifiers.</p>',
		$texy->toHtml('This **text is formatted .{color:red; background: gray;}** with *style .{font-weight: bold}* modifiers.'),
	);

	Assert::match(
		'<p>And this <span class="one" id="id">text has defined</span> class and id names.</p>',
		$texy->toHtml('And this "text has defined .[one two #id]" class and id names.'),
	);
});


test('a numeric class is a class like any other, a numeric style name is no style', function () {
	$texy = new Texy\Texy;
	Assert::same("<p class=\"start 5\">a</p>\n", $texy->toHtml('a .[start 5]'));
	Assert::same("<p style=\"color:red\">a</p>\n", $texy->toHtml('a .{5: x; color: red}'));

	Texy\Configurator::safeMode($texy);
	$texy->htmlPolicy->allowedClasses = ['5'];
	Assert::same("<p class=\"5\">a</p>\n", $texy->toHtml('a .[start 5]{5: x}'));
});


test('styles in the whitelist are compared regardless of case, as in CSS', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 0;
	$texy->htmlPolicy->allowedStyles = ['Color'];

	Assert::match(
		'<p><strong style="color:red">text</strong></p>',
		$texy->toHtml('**text .{COLOR: red; background: gray}**'),
	);
});


test('a custom property keeps its case, as in CSS', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 0;
	$texy->htmlPolicy->allowedStyles = ['--myColor'];

	Assert::same(['--myColor' => 'red', 'color' => 'blue'], Texy\Modifier::parse('{--myColor: red; Color: blue}')->styles);
	Assert::match(
		'<p><strong style="--myColor:red">text</strong></p>',
		$texy->toHtml('**text .{--myColor: red; --mycolor: blue}**'),
	);
});


test('attribute vs. style disambiguation', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 0;

	Assert::match(
		'<p role="note" dir="rtl" tabindex="0" style="width:50px">Text</p>',
		$texy->toHtml('Text .{role: note; dir: rtl; tabindex: 0; width: 50px}'),
	);

	Assert::match(
		'<p><strong loading="lazy" spellcheck="false" style="color:red">bold</strong></p>',
		$texy->toHtml('**bold .{loading: lazy; spellcheck: false; color: red}**'),
	);

	// individual transform properties are styles, none of them an attribute
	Assert::match(
		'<p style="translate:10px;rotate:45deg;scale:2">Text</p>',
		$texy->toHtml('Text .{translate: 10px; rotate: 45deg; scale: 2}'),
	);
});


test('an attribute name is a name, otherwise it is not an attribute', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutput->lineWrap = 0;

	Assert::same(['data-a.b_c' => '1', 'aria-label' => 'x'], Texy\Modifier::parse('{data-a.b_c: 1; aria-label: x}')->attrs);
	Assert::same([], Texy\Modifier::parse('{data-a onclick=alert(1) x: y}')->attrs);
	Assert::match(
		'<p style="data-a onclick=alert(1) x:y">Text</p>',
		$texy->toHtml('Text .{data-a onclick=alert(1) x: y}'),
	);
	Assert::same('', Texy\Output\Html\Element::formatAttrs(['a b' => 'x', 'a"' => 'x', 'a=' => 'x', '' => 'x']));
});


test('an unclosed bracket ends the modifier', function () {
	Assert::equal(new Texy\Modifier, Texy\Modifier::parse('{{'));
	Assert::equal(new Texy\Modifier, Texy\Modifier::parse('[a'));
	Assert::equal(new Texy\Modifier, Texy\Modifier::parse('(a'));
	Assert::equal(new Texy\Modifier(classes: ['a']), Texy\Modifier::parse('[a]{b'));
});


test('no part of a modifier holds the start of another one', function () {
	$texy = new Texy\Texy;
	Assert::same("<p title=\"c\">a .(b</p>\n", $texy->toHtml('a .(b .(c)'));
	Assert::same("<p class=\"c\">a .(b</p>\n", $texy->toHtml('a .(b .[c]'));
	Assert::same("<p>a .(b .[c)</p>\n", $texy->toHtml('a .(b .[c)'));
	Assert::same("<p title=\"b .c v.(1\">a</p>\n", $texy->toHtml('a .(b .c v.(1)'));
	Assert::same("<p title=\"b)\">a</p>\n", $texy->toHtml('a .(b\))'));
});


test('many modifiers that are not closed take linear time', function () {
	foreach (['.( ', '.[ .( .{ ', '.(a)[ ', '.>( '] as $fragment) {
		foreach (['%s', '### %s', "- a %s\n- a", '| %s', '"%s"'] as $text) {
			assertLinearTime(fn(int $n) => new Texy\Texy()->toHtml(sprintf($text, str_repeat($fragment, $n))), 4_000);
		}
	}
});
