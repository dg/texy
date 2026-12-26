<?php declare(strict_types=1);

/**
 * This file is part of the Texy! (https://texy.deegee.dev)
 * Copyright (c) 2004 David Grudl (https://davidgrudl.com)
 */

namespace Texy;


/**
 * Regular expression patterns
 */
class Patterns
{
	// Unicode character classes
	public const CHAR = 'A-Za-z\x{C0}-\x{2FF}\x{370}-\x{1EFF}';

	// marking meta-characters
	// any mark:              \x14-\x1F
	// CONTENT_MARKUP mark:   \x17-\x1F
	// CONTENT_REPLACED mark: \x16-\x1F
	// CONTENT_TEXTUAL mark:  \x15-\x1F
	// CONTENT_BLOCK mark:    \x14-\x1F
	public const MARK = '\x14-\x1F';

	// modifier .(title)[class]{style}
	public const MODIFIER = '(?:' . self::MODIFIER_START . '((?:' . self::MODIFIER_PARTS . '){1,3}?))';

	// modifier .(title)[class]{style}<>
	public const MODIFIER_H = '(?:' . self::MODIFIER_START . '((?:' . self::MODIFIER_PARTS . '|<>|>|=|<){1,4}?))';

	// modifier .(title)[class]{style}<>^
	public const MODIFIER_HV = '(?:' . self::MODIFIER_START . '((?:' . self::MODIFIER_PARTS . '|<>|>|=|<|\^|\-|\_){1,5}?))';

	// images   [* urls .(title)[class]{style} >]   '\[\* *+([^\n'.MARK.']{1,1000})'.MODIFIER.'? *+(\*|(?<!<)>|<)\]'
	public const IMAGE = '\[\*\ *+([^\n\x14-\x1F]{1,1000})(?:\ *+(?<=\ |^)\.((?:\([^)\n]++\)|\[[^\]\n]++\]|\{[^}\n]++\}){1,3}?))?\ *+(\*|(?<!<)>|<)\]';

	// links, url - doesn't end by :).,!?
	public const LINK_URL = '(?:\[[^\]\n]{1,1000}+\]|(?=[\w/+.~%&?@=_\#$])[^\s\x14-\x1F]{0,1000}?[^:);,.!?\s\x14-\x1F])'; // any url - doesn't end by :).,!?

	// dot of a modifier behind a space or at the start of a line; a run of spaces is scanned once, from its start
	private const MODIFIER_START = '(?:(?<!\ )\ ++|(?<=\ |^))\.';

	// dot inside a part of a modifier; no part holds the start of another modifier, so none is scanned repeatedly
	private const MODIFIER_DOT = '\.(?<!\ \.(?=[([{<>=^_-]))';

	private const MODIFIER_PARTS = '\((?:[^)\n.]++|(?<=\\\\)\)|' . self::MODIFIER_DOT . ')++\)' // title, may hold \)
		. '|\[(?:[^\]\n.]++|' . self::MODIFIER_DOT . ')++\]' // class
		. '|\{(?:[^}\n.]++|' . self::MODIFIER_DOT . ')++\}'; // style
}
