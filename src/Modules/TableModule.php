<?php declare(strict_types=1);

/**
 * This file is part of the Texy! (https://texy.deegee.dev)
 * Copyright (c) 2004 David Grudl (https://davidgrudl.com)
 */

namespace Texy\Modules;

use Texy;
use Texy\{HtmlElement, Modifier, Patterns, Regexp};
use function strlen;


/**
 * Processes table syntax with headers, colspan, and rowspan support.
 */
final class TableModule extends Texy\Module
{
	/** line dividing rows |---+--- */
	private const Separator = '\|[=-][+|=-]{2,}+';

	/** how many empty cells even up the short rows of one document */
	private const MaxEmptyCells = 10_000;

	/** @deprecated */
	public ?string $oddClass = null;

	/** @deprecated */
	public ?string $evenClass = null;
	private ?bool $disableTables = null;

	/** @var ?array{Texy\BlockParser, int}  where lines refused as a table without rows end */
	private ?array $refused = null;

	/** empty cells left for the document */
	private int $emptyCells = self::MaxEmptyCells;


	public function __construct(Texy\Texy $texy)
	{
		$this->texy = $texy;

		$texy->registerBlockPattern(
			$this->patternTable(...),
			'#^(?:' . Patterns::MODIFIER_HV . '\n)?' // .{color: red}
			. '\|.*()$#mU', // | ....
			'table',
		);
		$texy->addHandler('beforeParse', function (): void {
			$this->emptyCells = self::MaxEmptyCells;
			$this->refused = null;
		});
	}


	/**
	 * Callback for:.
	 *
	 * .(title)[class]{style}>
	 * |------------------
	 * | xxx | xxx | xxx | .(..){..}[..]
	 * |------------------
	 * | aa | bb | cc |
	 * @param  string[]  $matches
	 */
	public function patternTable(Texy\BlockParser $parser, array $matches): ?HtmlElement
	{
		if (
			$this->disableTables
			|| ($this->refused && $this->refused[0] === $parser && $parser->getOffset() <= $this->refused[1])
		) {
			return null;
		}

		[, $mMod] = $matches;
		// [1] => .(title)[class]{style}<>_

		$texy = $this->texy;

		$el = new HtmlElement('table');
		$mod = new Modifier($mMod);
		$mod->decorate($texy, $el);

		$parser->moveBackward();

		if ($parser->next('#^\|[\#=]+([\#=])(?![|\#=+])(.+)' . Patterns::MODIFIER_H . '?()$#Um', $matches)) {
			[, $mChar, $mContent, $mMod] = $matches;
			// [1] => # / =
			// [2] => .... with closing chars
			// [3] => .(title)[class]{style}<>

			$content = rtrim($mContent, ' ');
			$content = str_ends_with($content, '|') ? substr($content, 0, -1) : $content;
			$content = rtrim($content, $mChar);
			$mContent = $content === '' ? $mContent[0] : $content;

			$caption = $el->create('caption');
			$mod = new Modifier($mMod);
			$mod->decorate($texy, $caption);
			$caption->parseLine($texy, $mContent);
		}

		$isHead = false;
		$colModifier = [];
		$prevRow = []; // rowSpan building helper
		$rowCounter = 0;
		$colCounter = 0;
		$elPart = null;

		while (true) {
			if ($parser->next('#^' . self::Separator . '$#m', $matches)) { // line
				$isHead = !$isHead;
				$prevRow = [];
				continue;
			}

			if ($parser->next('#^\|(.*)(?:|\|[\ \t]*' . Patterns::MODIFIER_HV . '?)()$#U', $matches)) {
				// smarter head detection
				if ($rowCounter === 0 && !$isHead && $parser->next('#^' . self::Separator . '$#m', $foo)) {
					$isHead = true;
					$parser->moveBackward();
				}

				if ($elPart === null) {
					$elPart = $el->create($isHead ? 'thead' : 'tbody');

				} elseif (!$isHead && $elPart->getName() === 'thead') {
					$this->finishPart($elPart);
					$elPart = $el->create('tbody');
				}

				[, $mContent, $mMod] = $matches;
				// [1] => ....
				// [2] => .(title)[class]{style}<>_

				$elRow = $this->processRow($mContent, $mMod, $isHead, $texy, $prevRow, $colModifier, $colCounter, $rowCounter);

				if ($elRow->count()) {
					$elPart->add($elRow);
					$rowCounter++;
				} else { // redundant row
					foreach ($prevRow as $elCell) {
						$elCell->rowSpan--;
					}
				}

				continue;
			}

			break;
		}

		if ($elPart === null) { // invalid table
			$this->refused = [$parser, $parser->getOffset()];
			return null;
		}

		if ($elPart->getName() === 'thead') {
			// thead is optional, tbody is required
			$elPart->setName('tbody');
		}

		$this->finishPart($elPart);

		// event listener
		$texy->invokeHandlers('afterTable', [$parser, $el, $mod]);

		return $el;
	}


	/**
	 * @param  array<int, TableCellElement>  $prevRow
	 * @param  array<int, Modifier|null>  $colModifier
	 */
	private function processRow(
		string $content,
		string $mMod,
		bool $isHead,
		Texy\Texy $texy,
		array &$prevRow,
		array &$colModifier,
		int &$colCounter,
		int $rowCounter,
	): HtmlElement
	{
		$elRow = new HtmlElement('tr');
		$mod = new Modifier($mMod);
		$mod->decorate($texy, $elRow);

		$rowClass = $rowCounter % 2 === 0 ? $this->oddClass : $this->evenClass;
		if ($rowClass && !isset($mod->classes[$this->oddClass ?? '']) && !isset($mod->classes[$this->evenClass ?? ''])) {
			settype($elRow->attrs['class'], 'array');
			$elRow->attrs['class'][] = $rowClass;
		}

		$col = 0;
		$elCell = null;

		// special escape sequence \|
		$content = str_replace('\|', "\x13", $content);
		$content = Regexp::replace($content, '#\[[^\]]*+#', function (array $m): string { // HACK: support for [..|..]
			$pos = strrpos($m[0], '|');
			return $pos === false ? $m[0] : substr_replace($m[0], "\x13", $pos, 1);
		});

		foreach (explode('|', $content) as $cell) {
			$cell = strtr($cell, "\x13", '|');
			// rowSpan
			if (isset($prevRow[$col]) && ($matches = Regexp::match($cell, '#\^[\ \t]*$|\*??(.*)(?<![\ \t])[\ \t]++\^$#AU'))) {
				$prevRow[$col]->rowSpan++;
				$cell = $matches[1] ?? '';
				$prevRow[$col]->text .= "\n" . $cell;
				$col += $prevRow[$col]->colSpan;
				$elCell = null;
				continue;
			}

			// colSpan
			if ($cell === '' && $elCell) {
				$elCell->colSpan++;
				unset($prevRow[$col]);
				$col++;
				continue;
			}

			// common cell
			if ($elCell = $this->processCell($cell, $colModifier[$col], $isHead, $texy)) {
				$elRow->add($elCell);
				$prevRow[$col] = $elCell;
				$col++;
			}
		}

		// even up with empty cells, over the limit with one spanning the rest of the row
		while ($col < $colCounter) {
			$span = $this->emptyCells-- > 0 ? 1 : $colCounter - $col;
			if ($span > 1) {
				$prevRow = array_filter($prevRow, fn(int $i): bool => $i < $col, ARRAY_FILTER_USE_KEY);
			}

			$elCell = new TableCellElement;
			$elCell->colSpan = $span;
			$elCell->setName($isHead ? 'th' : 'td');
			if (isset($colModifier[$col])) {
				$colModifier[$col]->decorate($texy, $elCell);
			}

			$elRow->add($elCell);
			$prevRow[$col] = $elCell;
			$col += $span;
		}

		$colCounter = $col;
		return $elRow;
	}


	private function processCell(
		string $cell,
		?Modifier &$cellModifier,
		bool $isHead,
		Texy\Texy $texy,
	): ?TableCellElement
	{
		$end = Patterns::MODIFIER_HV . '?(?:(?<![\ \t])[\ \t]++)?()$';
		$matches = Regexp::match(
			$cell,
			'#(\*??)[\ \t]*' . Patterns::MODIFIER_HV . '??((?:(?!(?n:' . $end . '))(?:[^\ \t]++|[\ \t]++))*+)' . $end . '#AU',
		);
		if (!$matches) {
			return null;
		}

		[, $mHead, $mModCol, $mContent, $mMod] = $matches;
		// [1] => * ^
		// [2] => .(title)[class]{style}<>_
		// [3] => ....
		// [4] => .(title)[class]{style}<>_

		if ($mModCol) {
			$cellModifier = new Modifier($mModCol);
		}

		$mod = $cellModifier ? clone $cellModifier : new Modifier;
		$mod->setProperties($mMod);

		if (strlen($mModCol) > 1000) { // too long to be repeated in every cell
			$cellModifier = null;
		}

		$elCell = new TableCellElement;
		$elCell->setName($isHead || ($mHead === '*') ? 'th' : 'td');
		$mod->decorate($texy, $elCell);
		$elCell->text = $mContent;
		return $elCell;
	}


	/**
	 * Parse text in all cells.
	 */
	private function finishPart(HtmlElement $elPart): void
	{
		foreach ($elPart->getChildren() as $elRow) {
			assert($elRow instanceof HtmlElement);
			foreach ($elRow->getChildren() as $elCell) {
				assert($elCell instanceof TableCellElement);
				if ($elCell->colSpan > 1) {
					$elCell->attrs['colspan'] = $elCell->colSpan;
				}

				if ($elCell->rowSpan > 1) {
					$elCell->attrs['rowspan'] = $elCell->rowSpan;
				}

				$text = rtrim((string) $elCell->text);
				if (str_contains($text, "\n")) {
					// multiline parse as block
					// HACK: disable tables
					$this->disableTables = true;
					$elCell->parseBlock($this->texy, Texy\Helpers::outdent($text));
					$this->disableTables = false;
				} else {
					$elCell->parseLine($this->texy, ltrim($text));
				}

				if ($elCell->getText() === '') {
					$elCell->setText("\u{A0}"); // &nbsp;
				}
			}
		}
	}
}
