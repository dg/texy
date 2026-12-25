# Parsers

Texy has two parsers producing AST nodes:

- **`InlineParser`** (`src/Parsing/InlineParser.php`) – inline syntaxes inside lines,
- **`BlockParser`** (`src/Parsing/BlockParser.php`) – multi-line block constructs.

Neither is used directly; parsing goes through a **`ParseContext`** (`src/Parsing/ParseContext.php`), which holds one instance of each and exposes:

- `parseInline(string $text, int $baseOffset = 0): ContentNode`
- `parseBlock(string $text, int $baseOffset = 0): ContentNode` – clones the block parser, so nested block parsing is isolated from the outer parser's position state. Every level reads its whole content again, so blocks nest to `ParseContext::MaxDepth` levels only; deeper content is handed to the gap handler as text,
- `getBlockParser()` – access to the running block parser's navigation API (`next()`, `moveBackward()`).

This makes parsing recursive: any syntax handler can call `$context->parseInline()` / `parseBlock()` on extracted inner text and attach the resulting children to its node. Nesting of syntaxes happens **only** through this explicit recursion – the parsers never re-scan a handler's output.

The **`Engine`** (`src/Parsing/Engine.php`) owns the registry the parsers are built from. It is cumulative: a syntax registered again under its name gets the new pattern and handler but keeps its original position, and nothing is ever removed. Syntaxes of the application are kept apart from those of the language and precede them wherever the order of registration decides. The engine holds no security logic, that is the language's job. It expects normalized input – valid UTF-8, LF line endings and no `\r`, which `ParagraphModule` uses as the mark of a hard break.

## InlineParser

`InlineParser::parse()` walks the text left to right, holding **one candidate match per pattern** and refreshing it whenever the position moves past it:

1. **Candidates.** Each registered (and allowed) pattern contributes its first match; as the position advances, a stale candidate is re-searched from the current position. Searching each pattern only once up front would lose matches – a pattern returns non-overlapping matches, so a wrong early one (say, a `**` inside a code span pairing with the next `**`) would swallow the region where the right one sits.
2. **Best candidate wins.** The **leftmost** candidate is processed; at the same offset the **longer match wins**, an equal-length tie goes to a syntax of the application over a built-in one, and then to **registration order**. This is the entire collision-resolution mechanism.
3. **Handler call.** The syntax handler returns an `InlineNode`, a `ContentNode`, or `null`.
   - A `ContentNode` return is a **sequence**: its children are spliced into the result in place of a single node. An empty one consumes the match without emitting anything (useful for constructs that only collect data). Returning the result of `$context->parseInline()` directly therefore splices, not nests.
   - `null` means the handler **refused** the match: the text is left alone and later matches – including overlapping ones from other patterns – still get their chance. Invariant: the plain text preceding a match is emitted as a `TextNode` only once a handler *accepts*; a rejected match must not consume or duplicate it. Refusal doubles as a **priority mechanism**: a syntax that recognizes it should not win in a given context steps aside for the patterns behind it, without any global priority table.
4. **Text gaps** between accepted matches become `TextNode`s.

Because matching happens once on the raw input, a handler's output is never re-interpreted – there is no masking, no placeholder mechanism, no re-entry.

A handler sees only its own match, never the surrounding text. A pattern that needs a neighbouring character *as a value* (not merely as a guard) captures it through a lookbehind group: `(?:(?<=(.))|(?<!.))` puts the preceding character into group 1, or leaves it unset at the start of the text.

### Collisions in practice

- Different lengths of the same symbol (`***x***` vs `**x**` vs `*x*`) are resolved by the longer-match rule.
- Same position, same length: a syntax of the application precedes those of the language, then earlier registration wins. A block syntax compares no length: the earliest offset wins, then the application and the order of registration.
- Keep patterns specific (e.g. wikilink `[text|url]` requires the pipe, markdown link `[text](url)` requires `](`) so most collisions never arise.
- Patterns that can start at the same offset must end by the same rule and differ only in what follows: there the longer match is the more specific one. A pattern that rejects an end the other accepts runs past it and wins by length – two rules for one notation belong in one pattern.

### Patterns on long input

A pattern runs over a whole paragraph or document in one PCRE call, and the limits of PCRE hold per call: every iteration of a repeated group that can backtrack leaves a point on the JIT stack, and every iteration of any group counts toward `pcre.backtrack_limit`. A loop over lines, words or attributes is therefore possessive (`*+`); content running to a delimiter is built as `step (?: (?! end ) step )*+ end` instead of a lazy repeat (`PhraseModule::buildContentPattern()`), and recursion is unrolled to a fixed depth (`DelimitedBlockModule`). As the match limit still caps the number of iterations, a step takes as much at once as the end allows to pass over, a whole run of spaces rather than a single space.

A pattern must not scan one stretch of text again from each of its positions either, which takes quadratic time, without PCRE JIT nearly always. A run of spaces that may end the match is tried from its start only (`(?<! [ \t] ) [ \t]++`, as in front of a modifier), or `(*SKIP)` behind it moves the search past the run when the rest does not follow. Where an opening delimiter finds no closing one, those behind it would not find any either, so `(*SKIP)` or `(*COMMIT)` ends the search there; it is only correct where nothing in the skipped text can start a match of its own. `tests/Texy/long-input.phpt` checks such inputs without JIT.

### TextNode holds display text

`TextNode::$text` is **display text**: renderers escape it on output. Text gaps between matches hold the source verbatim – the parser applies no content policy. HTML entity decoding is a property of the *language*, not of the parser, so it is an ordinary registered syntax: Texy's `html/entity` (`HtmlModule`, disable via `$allowedSyntax['html/entity']`) turns each valid reference into its own `TextNode` with decoded content and an exact source range. The pattern and decoding logic are shared through `Helpers::EntityPattern` / `Helpers::decodeEntity()` so other languages (texy/markdown) reuse them. The exceptions holding literal source text are code-like content (`phrase/code`, `phrase/notexy` → `RawTextNode`, code blocks), where the author's characters are shown verbatim.

Every decoder that can create control characters must sanitize its output with `Helpers::stripControlChars()` – input normalization strips raw control bytes, but a decoded entity is born *after* normalization and would otherwise collide with the internal marker alphabet.

## BlockParser

Blocks never nest or overlap at parser level – every line belongs to at most one block construct. `BlockParser::parse()`:

1. Trims trailing newlines of the input (they are not part of any line, so `next()` never yields a phantom empty last line), then matches all registered block patterns against the whole text (multiline mode is forced) and sorts matches by position, then by registration order.
2. Walks the sorted matches; text between them goes to the **gap handler** – `ParagraphModule::parseText()` (the language sets it through `Engine::setGapHandler()`, parsing blocks without one throws).
3. Calls the syntax handler of each match. The handler may consume additional lines through the parser API. As in the inline parser, the handler returns a `BlockNode`, a `ContentNode` (a **sequence** of blocks spliced into the result; an empty one consumes the match silently), or `null` to reject – the position then stays for the gap handler.

The text in front of a match goes to the gap handler only once the handler accepts the match. A rejected match therefore stays in the gap together with the text around it, and a paragraph runs across it: `text\n1. item\nmore` with a single-item list is one paragraph. The gap is handed over earlier only when the handler asks for `getNodes()`; if it then rejects, the paragraph before the match ends there.

Handlers of multi-line structures use the navigation API on `$context->getBlockParser()`:

- **`next(string $pattern, ?array &$matches, ?array &$offsets = null): bool`** – matches the *next line* against the pattern (`Am` modifiers added automatically); on success fills `$matches`, advances past the line and returns `true`. Typical use: consuming successive list items or table rows in a loop.
- **`moveBackward(int $linesCount = 1): void`** – moves back over line endings; used when the registered pattern matched in the middle of a structure and the handler wants to re-read from its beginning with `next()`.
- **`getNodes(): array`** – the blocks produced so far at this nesting level, gap-handler output included; the last one is the block immediately preceding the current match. The call hands the text in front of the match to the gap handler first, so a paragraph sitting right before the construct is already there. This makes context-sensitive rules ("this construct may not interrupt a paragraph") a structural check instead of a fragile lookbehind, and since the nodes are live objects, a handler may deliberately graft consumed text onto the preceding block (lazy paragraph continuation).

## What else belongs to parsing

`parse()` returns the syntax tree, so whatever only recognizes the source happens before it returns:

- **Markup inside code blocks.** `DelimitedBlockModule` parses the content of `/--html` and `/--pre` with the HTML syntaxes only, of a bare `/--` with none, and of `/--texysource` as Texy, into the `$content` of `PreformattedNode`, `HtmlBlockNode` and `TexySourceNode`, mapped into the source by the block's `OffsetMap`. Renderers render that subtree and never reach for the parser. Typography never enters a `VerbatimBlockNode`, the common parent of all these blocks; the other transform passes treat the subtree as part of the document, so the headings of a `/--texysource` demo are headings of the document.
- **Syntax passes.** A pass registered with `Stage::Syntax` runs over the whole document at the end of `parse()`. The built-in `LinkReferenceModule::recognizeReferences()` moves the name of a link target written as `[ref]` or `[*img*]` into `LinkNode::$ref`; resolving it against definitions is left to the transform.

## ParagraphModule (the gap handler)

`ParagraphModule` is not pattern-based: it receives the text between block matches, splits it on blank lines, and parses each paragraph's inline content. Details that matter:

- A paragraph-level modifier (`.[class]` on its own line-end) is extracted before inline parsing.
- **Hard line breaks:** with `$texy->config->mergeLines` (default), a newline followed by indentation becomes a break, other newlines merge into spaces; without it every newline is a break. The break is carried through inline parsing as an internal `\r` marker inside text and expanded afterwards into `LineBreakNode`s – which is why `\r` can never occur in input text (normalization removed it) and why `stripControlChars` deliberately preserves `\x0D`.
- Text starting with a block-level HTML tag is parsed without soft-line-break processing and flagged `ParagraphNode::$blockHtml` – the renderer then emits no `<p>` wrapper.
- Whether a `<p>`, a non-text wrapper (`$htmlOutput->imageParagraphTag`, default `div`), or no wrapper is emitted is a **render-phase** decision based on analyzing the paragraph's children (text vs. replaced elements vs. markup) – see `Renderer::renderParagraph()`. In a paragraph this decision leaves without a wrapper, a hard break is plain whitespace, not `<br>`; the opening paragraph of a list item or definition goes through the same decision, and only then loses its wrapper.

## Other internal markers

- `\r` – hard line break marker inside `ParagraphModule` (see above).
- Bytes `\x15`–`\x17` are the marker alphabet of the typography pass ([architecture.md](architecture.md#typography-over-the-ast)). Input normalization strips all control bytes, so none of them can arrive from outside.
