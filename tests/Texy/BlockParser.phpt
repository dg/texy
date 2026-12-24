<?php declare(strict_types=1);

/**
 * Test: BlockParser - isolated tests for AST block parser.
 *
 * Note: Texy\Regexp adds 'ux' flags to all patterns.
 * In extended mode (x): # starts a comment, spaces are ignored.
 * Use \# for literal #, [ ] or \x20 for literal space.
 */

use Tester\Assert;
use Texy\Nodes\BlockNode;
use Texy\Parsing\{BlockParser, InlineParser, ParseContext};

require __DIR__ . '/../bootstrap.php';


/**
 * Create a stub InlineParser for isolated BlockParser tests.
 */
function createInlineParser(): InlineParser
{
	return new InlineParser([]);
}


/**
 * Simple block node for testing.
 */
class TestBlockNode extends BlockNode
{
	public function __construct(
		public string $type,
		public string $content = '',
	) {
	}
}


/**
 * Gap node for capturing text between matches.
 */
class GapNode extends BlockNode
{
	public function __construct(
		public string $content,
	) {
	}
}


/**
 * Helper to create a simple block handler.
 */
function createBlockHandler(string $type): Closure
{
	return fn(ParseContext $context, array $matches, array $offsets, string $name): TestBlockNode => new TestBlockNode($type, $matches[0]);
}


/**
 * Helper to create a gap handler that wraps text in GapNode.
 */
function createGapHandler(): Closure
{
	return fn(ParseContext $context, string $text, int $offset) => $text !== '' ? [new GapNode($text)] : [];
}


/**
 * Helper to create a null handler.
 */
function createNullHandler(): Closure
{
	return fn() => null;
}


// =============================================================================
// A. Basic functionality
// =============================================================================


/**
 * Helper to create BlockParser with context and parse text.
 */
function parseWithBlockParser(array $patterns, string $text): array
{
	$inlineParser = createInlineParser();
	$blockParser = new BlockParser($patterns, createGapHandler());
	$context = new ParseContext($inlineParser, $blockParser);
	return $blockParser->parse($context, $text)->children;
}


test('simple pattern match', function () {
	$nodes = parseWithBlockParser([
		'heading' => [
			// \# escapes # in extended mode, [ ] for literal space
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => createBlockHandler('heading'),
		],
	], "# Title\n");

	Assert::count(1, $nodes);
	Assert::type(TestBlockNode::class, $nodes[0]);
	Assert::same('heading', $nodes[0]->type);
});


test('multiple different patterns', function () {
	$nodes = parseWithBlockParser([
		'heading' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => createBlockHandler('heading'),
		],
		'rule' => [
			'pattern' => '~^---~m',
			'handler' => createBlockHandler('rule'),
		],
	], "# Title\n---\n");

	Assert::count(2, $nodes);
	Assert::same('heading', $nodes[0]->type);
	Assert::same('rule', $nodes[1]->type);
});


test('multiple matches of same pattern', function () {
	$nodes = parseWithBlockParser([
		'heading' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => createBlockHandler('heading'),
		],
	], "# One\n# Two\n# Three\n");

	Assert::count(3, $nodes);
	Assert::same('heading', $nodes[0]->type);
	Assert::same('heading', $nodes[1]->type);
	Assert::same('heading', $nodes[2]->type);
});


// =============================================================================
// B. Gap handler (text between matches)
// =============================================================================

test('text before match goes to gapHandler', function () {
	$nodes = parseWithBlockParser([
		'heading' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => createBlockHandler('heading'),
		],
	], "paragraph\n# Title\n");

	Assert::count(2, $nodes);
	Assert::type(GapNode::class, $nodes[0]);
	Assert::same("paragraph\n", $nodes[0]->content);
	Assert::type(TestBlockNode::class, $nodes[1]);
});


test('text after match goes to gapHandler', function () {
	$nodes = parseWithBlockParser([
		'heading' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => createBlockHandler('heading'),
		],
	], "# Title\nparagraph\n");

	Assert::count(2, $nodes);
	Assert::type(TestBlockNode::class, $nodes[0]);
	Assert::type(GapNode::class, $nodes[1]);
	Assert::same('paragraph', $nodes[1]->content); // trailing newlines are trimmed on entry
});


test('text between matches goes to gapHandler', function () {
	$nodes = parseWithBlockParser([
		'heading' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => createBlockHandler('heading'),
		],
	], "# One\nparagraph\n# Two\n");

	Assert::count(3, $nodes);
	Assert::type(TestBlockNode::class, $nodes[0]);
	Assert::type(GapNode::class, $nodes[1]);
	Assert::same("paragraph\n", $nodes[1]->content);
	Assert::type(TestBlockNode::class, $nodes[2]);
});


test('only text without matches', function () {
	$nodes = parseWithBlockParser([
		'heading' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => createBlockHandler('heading'),
		],
	], "just text\n");

	Assert::count(1, $nodes);
	Assert::type(GapNode::class, $nodes[0]);
	Assert::same('just text', $nodes[0]->content);
});


// =============================================================================
// C. Priority (registration order)
// =============================================================================

test('earlier registered pattern wins at same offset', function () {
	$firstCalled = false;
	$secondCalled = false;

	$nodes = parseWithBlockParser([
		'first' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => function (ParseContext $context) use (&$firstCalled) {
				$firstCalled = true;
				return new TestBlockNode('first');
			},
		],
		'second' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => function (ParseContext $context) use (&$secondCalled) {
				$secondCalled = true;
				return new TestBlockNode('second');
			},
		],
	], "# Title\n");

	Assert::true($firstCalled);
	Assert::false($secondCalled);
	Assert::count(1, $nodes);
	Assert::same('first', $nodes[0]->type);
});


// =============================================================================
// D. NULL handler return
// =============================================================================

test('null handler tries next pattern at same position', function () {
	$secondCalled = false;

	$nodes = parseWithBlockParser([
		'rejecting' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => createNullHandler(),
		],
		'accepting' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => function (ParseContext $context) use (&$secondCalled) {
				$secondCalled = true;
				return new TestBlockNode('accepted');
			},
		],
	], "# Title\n");

	Assert::true($secondCalled);
	Assert::count(1, $nodes);
	Assert::same('accepted', $nodes[0]->type);
});


test('all handlers return null - text goes to gapHandler', function () {
	$nodes = parseWithBlockParser([
		'rejecting' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => createNullHandler(),
		],
	], "# Title\n");

	Assert::count(1, $nodes);
	Assert::type(GapNode::class, $nodes[0]);
	Assert::same('# Title', $nodes[0]->content);
});


test('refused match stays in one gap with the text around it', function () {
	$gaps = [];
	$blockParser = new BlockParser([
		'rule' => [
			'pattern' => '~^---$~m',
			'handler' => createBlockHandler('rule'),
		],
		'rejecting' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => createNullHandler(),
		],
	], function (ParseContext $context, string $text, int $offset) use (&$gaps) {
		$gaps[] = [$offset, $text];
		return [];
	});
	$blockParser->parse(new ParseContext(createInlineParser(), $blockParser), "---\nbefore\n# One\n# Two\nafter\n---\nend", 10);

	Assert::same([[14, "before\n# One\n# Two\nafter\n"], [43, 'end']], $gaps);
});


test('refusal after getNodes() leaves the gap split', function () {
	$nodes = parseWithBlockParser([
		'rejecting' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => function (ParseContext $context) {
				$context->getBlockParser()->getNodes();
				return null;
			},
		],
	], "before\n# Title\nafter\n");

	Assert::count(2, $nodes);
	Assert::same("before\n", $nodes[0]->content);
	Assert::same("# Title\nafter", $nodes[1]->content);
});


// =============================================================================
// E. Method next() (iterative matching)
// =============================================================================

test('handler uses next() to consume multiple lines', function () {
	$nodes = parseWithBlockParser([
		'list' => [
			'pattern' => '~^-[ ](.+)~m',
			'handler' => function (ParseContext $context, array $matches) {
				$items = [$matches[1]];
				while ($context->getBlockParser()->next('~^-[ ](.+)~', $m)) {
					$items[] = $m[1];
				}
				return new TestBlockNode('list', implode(',', $items));
			},
		],
	], "- one\n- two\n- three\n");

	Assert::count(1, $nodes);
	Assert::same('list', $nodes[0]->type);
	Assert::same('one,two,three', $nodes[0]->content);
});


test('next() returns false at end of text', function () {
	$nextResult = null;

	parseWithBlockParser([
		'test' => [
			'pattern' => '~^test~m',
			'handler' => function (ParseContext $context) use (&$nextResult) {
				$nextResult = $context->getBlockParser()->next('~^more~', $m);
				return new TestBlockNode('test');
			},
		],
	], "test\n");

	Assert::false($nextResult);
});


test('next() advances position correctly', function () {
	$nodes = parseWithBlockParser([
		'block' => [
			'pattern' => '~^start~m',
			'handler' => function (ParseContext $context) {
				// Consume "middle" line
				$context->getBlockParser()->next('~^middle~', $m);
				// Don't consume "after" - it should go to gapHandler
				return new TestBlockNode('block');
			},
		],
	], "start\nmiddle\nafter\n");

	Assert::count(2, $nodes);
	Assert::same('block', $nodes[0]->type);
	Assert::type(GapNode::class, $nodes[1]);
	Assert::same('after', $nodes[1]->content);
});


// =============================================================================
// F. Method moveBackward()
// =============================================================================

test('moveBackward allows next pattern to match', function () {
	$nodes = parseWithBlockParser([
		'quote' => [
			'pattern' => '~^>[ ](.+)~m',
			'handler' => function (ParseContext $context, array $matches) {
				$lines = [$matches[1]];
				while ($context->getBlockParser()->next('~^(.+)~', $m)) {
					if (!str_starts_with($m[0], '> ')) {
						$context->getBlockParser()->moveBackward();
						break;
					}
					$lines[] = substr($m[0], 2);
				}
				return new TestBlockNode('quote', implode("\n", $lines));
			},
		],
		'other' => [
			'pattern' => '~^other~m',
			'handler' => createBlockHandler('other'),
		],
	], "> quote1\n> quote2\nother\n");

	Assert::count(2, $nodes);
	Assert::same('quote', $nodes[0]->type);
	Assert::same("quote1\nquote2", $nodes[0]->content);
	Assert::same('other', $nodes[1]->type);
});


// =============================================================================
// G. Edge cases
// =============================================================================

test('empty text returns empty array', function () {
	$nodes = parseWithBlockParser([
		'heading' => [
			'pattern' => '~^\#[ ](.+)~m',
			'handler' => createBlockHandler('heading'),
		],
	], '');

	Assert::same([], $nodes);
});


test('no patterns registered', function () {
	$nodes = parseWithBlockParser([], "text\n");

	Assert::count(1, $nodes);
	Assert::type(GapNode::class, $nodes[0]);
	Assert::same('text', $nodes[0]->content);
});


test('handler receives correct pattern name', function () {
	$receivedName = null;

	parseWithBlockParser([
		'my/custom-pattern' => [
			'pattern' => '~^test~m',
			'handler' => function (ParseContext $context, $matches, $offsets, $name) use (&$receivedName) {
				$receivedName = $name;
				return new TestBlockNode('test');
			},
		],
	], "test\n");

	Assert::same('my/custom-pattern', $receivedName);
});


test('handler receives offsets', function () {
	$receivedOffsets = null;

	parseWithBlockParser([
		'test' => [
			'pattern' => '~^(prefix)(.+)~m',
			'handler' => function (ParseContext $context, $matches, $offsets) use (&$receivedOffsets) {
				$receivedOffsets = $offsets;
				return new TestBlockNode('test');
			},
		],
	], "prefixcontent\n");

	Assert::same(0, $receivedOffsets[0]); // whole match
	Assert::same(0, $receivedOffsets[1]); // "prefix"
	Assert::same(6, $receivedOffsets[2]); // "content"
});


// =============================================================================
// H. Range tracking
// =============================================================================


test('offsets of the handler and of next() are byte-based and shifted by the base offset', function () {
	$received = [];
	$blockParser = new BlockParser([
		'list' => [
			'pattern' => '~^-[ ](.+)~m',
			'handler' => function (ParseContext $context, array $matches, array $offsets) use (&$received) {
				$received[] = $offsets;
				while ($context->getBlockParser()->next('~^-[ ](.+)~', $m, $o)) {
					$received[] = $o;
				}
				return new TestBlockNode('list');
			},
		],
	], createGapHandler());
	$context = new ParseContext(createInlineParser(), $blockParser);
	$blockParser->parse($context, "日本\n- one\n- two\n", baseOffset: 100);

	// "日本\n" is 7 bytes
	Assert::same([[107, 109], [113, 115]], $received);
});


// =============================================================================
// I. Node sequences (ContentNode return)
// =============================================================================

test('handler returns ContentNode - children are spliced into the result', function () {
	$nodes = parseWithBlockParser([
		'double' => [
			'pattern' => '~^double~m',
			'handler' => fn() => new Texy\Nodes\ContentNode([
				new TestBlockNode('one'),
				new TestBlockNode('two'),
			]),
		],
	], "double\n");

	Assert::count(2, $nodes);
	Assert::same('one', $nodes[0]->type);
	Assert::same('two', $nodes[1]->type);
});


test('empty ContentNode consumes the match without emitting anything', function () {
	$nodes = parseWithBlockParser([
		'collector' => [
			'pattern' => '~^\[def][ ](.+)~m',
			'handler' => fn() => new Texy\Nodes\ContentNode,
		],
	], "before\n[def] url\nafter\n");

	// the definition line is consumed (not passed to the gap handler), yet adds no node
	Assert::count(2, $nodes);
	Assert::same("before\n", $nodes[0]->content);
	Assert::same('after', $nodes[1]->content);
});


// =============================================================================
// J. getNodes() (previously parsed blocks)
// =============================================================================

test('getNodes() shows previous blocks including gap output', function () {
	$seen = null;

	parseWithBlockParser([
		'rule' => [
			'pattern' => '~^---~m',
			'handler' => function (ParseContext $context) use (&$seen) {
				$seen = $context->getBlockParser()->getNodes();
				return new TestBlockNode('rule');
			},
		],
	], "paragraph\n---\n");

	// the text in front of the match goes to the gap handler first, so its node is visible
	Assert::count(1, $seen);
	Assert::type(GapNode::class, $seen[0]);
	Assert::same("paragraph\n", $seen[0]->content);
});


test('getNodes() is empty for the first block', function () {
	$seen = null;

	parseWithBlockParser([
		'rule' => [
			'pattern' => '~^---~m',
			'handler' => function (ParseContext $context) use (&$seen) {
				$seen = $context->getBlockParser()->getNodes();
				return new TestBlockNode('rule');
			},
		],
	], "---\ntext\n");

	Assert::same([], $seen);
});


test('nested parseBlock() has its own node list', function () {
	$outer = $innerResult = null;

	parseWithBlockParser([
		'wrapper' => [
			'pattern' => '~^wrap:[ ](.+)~m',
			'handler' => function (ParseContext $context, array $matches) use (&$outer, &$innerResult) {
				$innerResult = $context->parseBlock($matches[1])->children;
				$outer = $context->getBlockParser()->getNodes(); // nested parse must not touch this list
				return new TestBlockNode('wrapper');
			},
		],
	], "first\nwrap: inner text\n");

	Assert::count(1, $innerResult);
	Assert::same('inner text', $innerResult[0]->content);
	Assert::count(1, $outer);          // still only the gap node of the outer level
	Assert::type(GapNode::class, $outer[0]);
});


// =============================================================================
// K. Trailing newlines
// =============================================================================

test('trailing newlines do not produce a phantom empty line for next()', function () {
	$lines = [];

	parseWithBlockParser([
		'fence' => [
			'pattern' => '~^```~m',
			'handler' => function (ParseContext $context) use (&$lines) {
				while ($context->getBlockParser()->next('~[^\n]*~', $m)) {
					$lines[] = $m[0];
				}
				return new TestBlockNode('fence');
			},
		],
	], "```\ncode\n");

	Assert::same(['code'], $lines); // no phantom '' after the last line
});


test('empty line inside the text still reaches next()', function () {
	$lines = [];

	parseWithBlockParser([
		'fence' => [
			'pattern' => '~^```~m',
			'handler' => function (ParseContext $context) use (&$lines) {
				while ($context->getBlockParser()->next('~[^\n]*~', $m)) {
					$lines[] = $m[0];
				}
				return new TestBlockNode('fence');
			},
		],
	], "```\na\n\nb\n");

	Assert::same(['a', '', 'b'], $lines);
});


test('nested blocks leave nothing for the garbage collector', function () {
	$texy = new Texy\Texy;
	$texy->parse('a');
	gc_collect_cycles();
	$document = $texy->parse("> a\n\n- b\n\n  c\n\n/--div\nd\n\\--\n\n|e\n|f ^");
	Assert::same(0, gc_collect_cycles());
	Assert::count(4, $document->content->children);
});
