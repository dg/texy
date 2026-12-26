<?php declare(strict_types=1);

/**
 * Test: blocks nest up to BlockParser::MaxDepth.
 */

use Tester\Assert;
use Texy\BlockParser;

require __DIR__ . '/../bootstrap.php';


test('blocks nested deeper are a paragraph', function () {
	$html = processSafely(str_repeat('> ', BlockParser::MaxDepth - 1) . 'a');
	Assert::same(BlockParser::MaxDepth - 1, substr_count($html, '<blockquote>'));
	Assert::match('a', trim(strip_tags($html)));

	$html = processSafely(str_repeat('> ', BlockParser::MaxDepth + 2) . 'a');
	Assert::same(BlockParser::MaxDepth, substr_count($html, '<blockquote>'));
	Assert::match('&gt; &gt; a', trim(strip_tags($html)));
});


test('lists', function () {
	$list = fn(int $depth) => implode("\n", array_map(fn(int $i) => str_repeat(' ', $i) . '- a', range(0, $depth - 1)));
	Assert::same(BlockParser::MaxDepth - 1, substr_count(processSafely($list(BlockParser::MaxDepth - 1)), '<ul>'));
	Assert::same(BlockParser::MaxDepth, substr_count(processSafely($list(BlockParser::MaxDepth + 20)), '<ul>'));
});


test('delimited blocks', function () {
	$html = (new Texy\Texy)->process(str_repeat("/--div\n", 50) . 'a' . str_repeat("\n\\--", 50) . "\n\nb");
	Assert::same(50, substr_count($html, '<div>'));
	Assert::match('%A%</div>%A?%<p>b</p>', $html);

	$html = (new Texy\Texy)->process(str_repeat("/--div\n", 5000) . 'a');
	Assert::same(BlockParser::MaxDepth, substr_count($html, '<div>'));
});


test('the depth is counted for each document', function () {
	$text = str_repeat('> ', 60) . 'a';
	Assert::same(60, substr_count(processSafely($text), '<blockquote>'));
	Assert::same(60, substr_count(processSafely($text), '<blockquote>'));
	Assert::same(120, substr_count(processSafely("$text\n\nb\n\n$text"), '<blockquote>'));
});
