<?php declare(strict_types=1);

/**
 * Test: Modifiers
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('disabled classes and styles', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutputModule->lineWrap = 0;
	$texy->allowedClasses = false;
	$texy->allowedStyles = false;

	Assert::match(
		'<p>This <strong>text is formatted</strong> with <em>style</em> modifiers.</p>',
		$texy->process('This **text is formatted .{color:red; background: gray;}** with *style .{font-weight: bold}* modifiers.'),
	);

	Assert::match(
		'<p>And this <span>text has defined</span> class and id names.</p>',
		$texy->process('And this "text has defined .[one two #id]" class and id names.'),
	);
});


test('filtered classes and styles', function () {
	$texy = new Texy\Texy;
	$texy->htmlOutputModule->lineWrap = 0;
	$texy->allowedClasses = ['one', '#id'];
	$texy->allowedStyles = ['color'];

	Assert::match(
		'<p>This <strong style="color:red">text is formatted</strong> with <em>style</em> modifiers.</p>',
		$texy->process('This **text is formatted .{color:red; background: gray;}** with *style .{font-weight: bold}* modifiers.'),
	);

	Assert::match(
		'<p>And this <span class="one" id="id">text has defined</span> class and id names.</p>',
		$texy->process('And this "text has defined .[one two #id]" class and id names.'),
	);
});


test('no part of a modifier holds the start of another one', function () {
	$texy = new Texy\Texy;
	Assert::same("<p title=\"c\">a .(b</p>\n", $texy->process('a .(b .(c)'));
	Assert::same("<p class=\"c\">a .(b</p>\n", $texy->process('a .(b .[c]'));
	Assert::same("<p>a .(b .[c)</p>\n", $texy->process('a .(b .[c)'));
	Assert::same("<p title=\"b .c v.(1\">a</p>\n", $texy->process('a .(b .c v.(1)'));
	Assert::same("<p title=\"b)\">a</p>\n", $texy->process('a .(b\))'));
});


test('many modifiers that are not closed take linear time', function () {
	foreach (['.( ', '.[ .( .{ ', '.(a)[ ', '.>( '] as $fragment) {
		foreach (['%s', '### %s', "- a %s\n- a", '| %s', '"%s"'] as $text) {
			assertLinearTime(fn(int $n) => (new Texy\Texy)->process(sprintf($text, str_repeat($fragment, $n))), 1000);
		}
	}
});
