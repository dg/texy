<?php declare(strict_types=1);

/**
 * This file is part of the Texy! (https://texy.deegee.dev)
 * Copyright (c) 2004 David Grudl (https://davidgrudl.com)
 */

namespace Texy;


/**
 * Regular expression patterns.
 */
class Patterns
{
	// Unicode character classes
	public const Letter = 'A-Za-z\x{C0}-\x{2FF}\x{370}-\x{1EFF}';

	// modifier .(title)[class]{style}
	public const Modifier = '(?x: ' . self::ModifierStart . ' ((?: ' . self::ModifierParts . ' ){1,3}?) )';

	// modifier .(title)[class]{style}<>
	public const ModifierHAlign = '(?x: ' . self::ModifierStart . ' ((?: ' . self::ModifierParts . ' |
		<> | > | = | <                # horizontal alignment
	){1,4}?) )';

	// modifier .(title)[class]{style}<>^
	public const ModifierHVAlign = '(?x: ' . self::ModifierStart . ' ((?: ' . self::ModifierParts . ' |
		<> | > | = | < |              # horizontal alignment
		\^ | - | _                    # vertical alignment
	){1,5}?) )';

	// links, url - doesn't end by :;,.!? and takes ) only to close its own (
	public const LinkUrl = <<<'X'
		(?x:
			\[ [^]\n]{1,1000}+ ]             # link text in brackets
			|
			(?= [\w/+.\~%&?@=_#$] )          # URL must start with these chars
			(?:
				[:;,.!?]*+                   # URL must not end with these chars
				(?: [^\s\p{Z}\p{Cf}():;,.!?]++ | \( [^\s\p{Z}\p{Cf}()]{0,100}+ \) | \( )  # URL body, parentheses balanced, no space or invisible char
			)++
		)
		X;

	public const Email = '(?x:
		[' . self::Letter . ']                 # first char
		[0-9.+_' . self::Letter . '-]{0,63}    # local part
		@
		[0-9.+_' . self::Letter . '-]{1,252}   # domain
		\.
		[' . self::Letter . ']{2,19}           # TLD
	)';

	// dot of a modifier behind a space or at the start of a line; a run of spaces is scanned once, from its start
	private const ModifierStart = '(?: (?<! [ \t] ) [ \t]++ | (?<= [ \t] | ^ ) ) \.';

	// dot inside a part of a modifier; no part holds the start of another modifier, so none is scanned repeatedly
	private const ModifierDot = '\. (?<! [ \t] \. (?= [([{<>=^_-] ) )';

	private const ModifierParts = '
		\( (?: [^)\n.]++ | (?<= \\\ ) \) | ' . self::ModifierDot . ' )++ \) |  # title, may hold \)
		\[ (?: [^]\n.]++ | ' . self::ModifierDot . ' )++ ] |                 # class
		\{ (?: [^}\n.]++ | ' . self::ModifierDot . ' )++ }                   # style
	';
}
