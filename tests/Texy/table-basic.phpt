<?php declare(strict_types=1);

/**
 * Test: parse - Tables.
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('simple table', function () {
	$texy = new Texy\Texy;

	Assert::match(
		<<<'HTML'
			<table>
				<tbody>
					<tr>
						<td>A</td>

						<td>B</td>
					</tr>

					<tr>
						<td>C</td>

						<td>D</td>
					</tr>
				</tbody>
			</table>
			HTML,
		$texy->toHtml(<<<'XX'
			| A | B |
			| C | D |
			XX),
	);
});


test('a | divides cells unless it is escaped or stands inside brackets', function () {
	$cells = function (string $row): array {
		$table = new Texy\Texy()->parse($row)->findFirst(Texy\Nodes\TableNode::class);
		return array_map(fn($cell) => $cell->getPlainText(), $table->rows[0]->cells);
	};

	Assert::same(['a | b', 'c'], $cells('| a \| b | c |'));
	Assert::same(['[a|b|c]', 'd'], $cells('| [a|b|c] | d |'));
	Assert::same(['a [ b', 'c', 'd'], $cells('| a [ b | c | d |'));

	Assert::contains('<td title="a | b">x</td>', new Texy\Texy()->toHtml('| .(a \| b) x | y |'));
	Assert::contains('<td title="a | b">x</td>', new Texy\Texy()->toHtml('| x .(a \| b) | y |'));
});


test('separators in front of the first row are part of the table, alone they are text', function () {
	$texy = new Texy\Texy;
	$blocks = fn(string $source) => array_map(
		fn($node) => [$node::class, $node->range->offset],
		$texy->parse($source)->content->children,
	);

	Assert::same([[Texy\Nodes\TableNode::class, 0]], $blocks("|---\n|---\n|a"));
	Assert::same([[Texy\Nodes\ParagraphNode::class, 0]], $blocks("|---\n|---\na"));

	// the modifier belongs to the list, the separator behind it is lost with it
	Assert::same(
		[[Texy\Nodes\ListNode::class, 0], [Texy\Nodes\ParagraphNode::class, 15], [Texy\Nodes\TableNode::class, 20]],
		$blocks("- a\n- b\n  .[c]\n|---\n|a"),
	);
});


test('short rows are evened up by empty cells, over the limit by one spanning the rest', function () {
	$texy = new Texy\Texy;
	$source = str_repeat('|a', 200) . "\n" . str_repeat("|a\n", 200) . '|b|^';
	$document = $texy->parse($source);
	$rows = $document->findFirst(Texy\Nodes\TableNode::class)->rows;
	$widths = array_map(fn($row) => array_sum(array_column($row->cells, 'colspan')), $rows);

	Assert::same(200, count($rows[1]->cells));
	Assert::same([1, 199], array_column($rows[200]->cells, 'colspan'));
	Assert::same(2, $rows[200]->cells[1]->rowspan);
	Assert::same([200, 1], [...array_unique($widths)]);
	Assert::same(200 + 201 + 10_000 + 150, count($document->find(Texy\Nodes\TableCellNode::class)));

	// every document has a limit of its own
	Assert::same(200 + 201 + 10_000 + 150, count($texy->parse($source)->find(Texy\Nodes\TableCellNode::class)));
});


test('a wide row above many short ones takes linear time', function () {
	assertLinearTime(fn(int $n) => new Texy\Texy()->parse(str_repeat('|a', $n) . "\n" . str_repeat("|a\n", $n)), 2_000);
});
