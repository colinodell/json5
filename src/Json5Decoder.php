<?php

/*
 * This file is part of the colinodell/json5 package.
 *
 * (c) Colin O'Dell <colinodell@gmail.com>
 *
 * Based on the official JSON5 implementation for JavaScript (https://github.com/json5/json5)
 *  - (c) 2012-2016 Aseem Kishore and others (https://github.com/json5/json5/contributors)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ColinODell\Json5;

final class Json5Decoder
{
    // Regex character-class contents for ES5 IdentifierStart and IdentifierPart (ZWNJ and ZWJ are allowed as parts)
    private const IDENTIFIER_START = '\$_\p{L}\p{Nl}';
    private const IDENTIFIER_PART = self::IDENTIFIER_START . '\p{Mn}\p{Mc}\p{Nd}\p{Pc}\x{200C}\x{200D}';

    private int $length;
    private int $at = 0;
    private ?string $currentByte;
    private int $lineNumber = 1;
    private int $depth = 1;
    private int $currentLineStartsAt = 0;

    /**
     * Private constructor.
     */
    private function __construct(
        private string $json,
        private bool $associative = false,
        private int $maxDepth = 512,
        private bool $castBigIntToString = false
    ) {
        $this->length = \strlen($json);
        $this->currentByte = $this->getByte(0);

        // Besides rejecting malformed input, this lets PHP flag the string as valid UTF-8 so the /u matches in match()
        // skip re-validating the whole input on every call. PHP only sets that flag after a /u match at offset 0.
        if (\preg_match('//u', $this->json) !== 1) {
            $this->throwSyntaxErrorAt(self::findInvalidUtf8($this->json), 'Malformed UTF-8 characters, possibly incorrectly encoded');
        }
    }

    /**
     * Find the byte offset of the first invalid UTF-8 sequence in a string known to contain one.
     */
    private static function findInvalidUtf8(string $json): int
    {
        // Scan in chunks: one match over a multi-megabyte subject would exceed pcre.backtrack_limit
        $chunkSize = 65536;
        $offset = 0;
        do {
            $chunk = \substr($json, $offset, $chunkSize);
            \preg_match('/\A(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})*+/', $chunk, $matches);
            $validLength = \strlen($matches[0] ?? '');
            $offset += $validLength;
            // A match ending in the last 3 bytes of a full chunk may just have hit a character split by the chunk boundary
        } while (\strlen($chunk) === $chunkSize && $validLength > $chunkSize - 4);

        return $offset;
    }

    /**
     * Takes a JSON encoded string and converts it into a PHP variable.
     *
     * The parameters exactly match PHP's json_decode() function - see
     * http://php.net/manual/en/function.json-decode.php for more information.
     *
     * @param string    $json        The JSON string being decoded.
     * @param bool|null $associative When TRUE, returned objects will be converted into associative arrays.
     * @param int       $depth       User specified recursion depth.
     * @param int       $flags       Bitmask of JSON decode options.
     *
     * @throws SyntaxError if the JSON encoded string could not be parsed.
     */
    public static function decode(string $json, ?bool $associative = false, int $depth = 512, int $flags = 0): mixed
    {
        // Try parsing with json_decode first, since that's much faster (it throws on a depth below 1)
        if ($depth >= 1) {
            try {
                $result = \json_decode($json, $associative, $depth, $flags);
                if (\json_last_error() === \JSON_ERROR_NONE) {
                    return $result;
                }
            } catch (\Throwable $e) {
                // ignore exception, continue parsing as JSON5
            }
        }

        // Fall back to JSON5 if that fails
        $associative = $associative === true || ($associative === null && $flags & \JSON_OBJECT_AS_ARRAY);
        $castBigIntToString = (bool) ($flags & \JSON_BIGINT_AS_STRING);

        $decoder = new self($json, $associative, $depth, $castBigIntToString);

        $result = $decoder->value();
        $decoder->white();
        if ($decoder->currentByte !== null) {
            $decoder->throwSyntaxError('Syntax error');
        }

        return $result;
    }

    private function getByte(int $at): ?string
    {
        if ($at >= $this->length) {
            return null;
        }

        return $this->json[$at];
    }

    private function currentChar(): ?string
    {
        if ($this->at >= $this->length) {
            return null;
        }

        return \mb_substr(\substr($this->json, $this->at, 4), 0, 1);
    }

    /**
     * Parse the next character.
     */
    private function next(): void
    {
        if ($this->currentByte === "\n" || ($this->currentByte === "\r" && $this->peek() !== "\n")) {
            $this->lineNumber++;
            $this->currentLineStartsAt = $this->at + 1;
        }

        $this->at++;

        $this->currentByte = $this->getByte($this->at);
    }

    /**
     * Parse the next character if it matches $c or fail.
     */
    private function nextOrFail(string $c): void
    {
        if ($c !== $this->currentByte) {
            $this->throwSyntaxError(\sprintf(
                'Expected %s instead of %s',
                self::renderChar($c),
                self::renderChar($this->currentChar())
            ));
        }

        $this->next();
    }

    /**
     * Get the next character without consuming it or
     * assigning it to the ch variable.
     */
    private function peek(): ?string
    {
        return $this->getByte($this->at + 1);
    }

    /**
     * Attempt to match a regular expression at the current position.
     *
     * The regex must be anchored with \G and must not be able to match "\r" or "\n": unlike next(), this doesn't track line
     * numbers.
     */
    private function match(string $regex): ?string
    {
        if (\preg_match($regex, $this->json, $matches, 0, $this->at) !== 1) {
            return null;
        }

        $this->at += \strlen($matches[0]);
        $this->currentByte = $this->getByte($this->at);

        return $matches[0];
    }

    /**
     * Parse an identifier.
     *
     * Normally, reserved words are disallowed here, but we
     * only use this for unquoted object keys, where reserved words are allowed,
     * so we don't check for those here. References:
     * - http://es5.github.com/#x7.6
     * - https://developer.mozilla.org/en/Core_JavaScript_1.5_Guide/Core_Language_Features#Variables
     * - http://docstore.mik.ua/orelly/webprog/jscript/ch02_07.htm
     */
    private function identifier(): string
    {
        $match = $this->match(
            '/\G(?:[' . self::IDENTIFIER_START . ']|\\\\u[0-9A-Fa-f]{4})(?:[' . self::IDENTIFIER_PART . ']|\\\\u[0-9A-Fa-f]{4})*/u'
        );

        if ($match === null) {
            $this->throwSyntaxError('Bad identifier as unquoted key');
        }

        if (!\str_contains($match, '\\')) {
            return $match;
        }

        $unescaped = \preg_replace_callback(
            '/(?:\\\\u[0-9A-Fa-f]{4})+/',
            fn (array $m): string => $this->decodeUnicodeEscapes($m[0]),
            $match
        );
        \assert($unescaped !== null);

        // Escaped characters must still be valid identifier characters
        if (\preg_match('/\A[' . self::IDENTIFIER_START . '][' . self::IDENTIFIER_PART . ']*\z/u', $unescaped) !== 1) {
            $this->throwSyntaxError('Bad identifier as unquoted key');
        }

        return $unescaped;
    }

    /**
     * Decode a run of one or more \uXXXX escapes, which may encode surrogate pairs.
     */
    private function decodeUnicodeEscapes(string $escaped): string
    {
        try {
            $decoded = \json_decode('"' . $escaped . '"', false, 1, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $this->throwSyntaxError($e->getMessage());
        }

        \assert(\is_string($decoded));

        return $decoded;
    }

    private function number(): int|float|string
    {
        $negative = false;
        if ($this->currentByte === '-' || $this->currentByte === '+') {
            $negative = $this->currentByte === '-';
            $this->next();
        }

        if ($this->currentByte === 'I') {
            $this->word();

            return $negative ? -INF : INF;
        }

        if ($this->currentByte === 'N') {
            $this->word();

            // -NaN is also NaN
            return NAN;
        }

        if ($this->currentByte === '0' && ($this->peek() === 'x' || $this->peek() === 'X')) {
            $this->next();
            $this->next();
            $hex = $this->match('/\G[A-Fa-f0-9]+/');
            if ($hex === null) {
                $this->throwSyntaxError('Bad hex number');
            }

            // PHP_INT_MIN has no positive int counterpart, so hexdec() can only return it as a float
            if ($negative && \ltrim(\strtolower($hex), '0') === \dechex(\PHP_INT_MIN)) {
                return \PHP_INT_MIN;
            }

            $number = \hexdec($hex);
            if (!\is_finite((float) $number)) {
                $this->throwSyntaxError('Bad number');
            }

            return $negative ? -$number : $number;
        }

        $number = ($negative ? '-' : '') . $this->decimalLiteral();
        if (!\is_numeric($number) || !\is_finite((float) $number)) {
            $this->throwSyntaxError('Bad number');
        }

        // Adding 0 will automatically cast this to an int or float
        $asIntOrFloat = $number + 0;

        if ($this->castBigIntToString && \is_float($asIntOrFloat) && \preg_match('/^-?\d+$/', $number) === 1) {
            return $number;
        }

        return $asIntOrFloat;
    }

    /**
     * Scan an unsigned decimal literal, which may not be valid; number() checks that.
     */
    private function decimalLiteral(): string
    {
        $string = '';

        if ($this->currentByte === '0') {
            $string = '0';
            $this->next();
            if (\is_numeric($this->currentByte)) {
                $this->throwSyntaxError('Octal literal');
            }
        }

        // @codingStandardsIgnoreStart
        if ((\is_numeric($this->currentByte) || $this->currentByte === '.') && ($match = $this->match('/\G\d*\.?\d*/')) !== null) {
            $string .= $match;
        }
        if (($this->currentByte === 'E' || $this->currentByte === 'e') && ($match = $this->match('/\G[Ee][-+]?\d*/')) !== null) {
            $string .= $match;
        }
        // @codingStandardsIgnoreEnd

        return $string;
    }

    private function string(): string
    {
        $string = '';

        $delim = $this->currentByte;
        $this->next();
        while ($this->currentByte !== null) {
            if ($this->currentByte === $delim) {
                $this->next();

                return $string;
            }

            if ($this->currentByte === '\\') {
                $unescaped = $this->escapeSequence();
                if ($unescaped === null) {
                    break;
                }

                $string .= $unescaped;
                continue;
            }

            // The only line terminators JSON5 allows unescaped in strings are U+2028 and U+2029
            if ($this->currentByte === "\n" || $this->currentByte === "\r") {
                break;
            }

            $string .= $this->currentByte;
            $this->next();
        }

        $this->throwSyntaxError('Bad string');
    }

    /**
     * Consume the escape sequence starting at the current backslash and return what it stands for, or null if it is
     * invalid.
     */
    private function escapeSequence(): ?string
    {
        if ($this->peek() === 'u' && ($unicodeEscaped = $this->match('/\G(?:\\\\u[A-Fa-f0-9]{4})+/')) !== null) {
            return $this->decodeUnicodeEscapes($unicodeEscaped);
        }

        $this->next();
        if ($this->currentByte === null) {
            return null;
        }

        if ($this->currentByte === 'x') {
            $hex = \substr($this->json, $this->at + 1, 2);
            if (\strlen($hex) !== 2 || !\ctype_xdigit($hex)) {
                return null;
            }

            $this->at += 3;
            $this->currentByte = $this->getByte($this->at);

            return (string) \mb_chr((int) \hexdec($hex), 'UTF-8');
        }

        if ($this->currentByte === "\r") {
            if ($this->peek() === "\n") {
                $this->next();
            }
            $unescaped = '';
        } elseif ($this->atUnicodeLineTerminator()) {
            // Line continuation
            $this->next();
            $this->next();
            $this->lineNumber++;
            $this->currentLineStartsAt = $this->at + 1;
            $unescaped = '';
        } elseif (($escapee = self::getEscapee($this->currentByte)) !== null) {
            $unescaped = $escapee;
        } elseif ($this->currentByte === '0') {
            // \0 is only allowed when it is not followed by a decimal digit
            if (\ctype_digit((string) $this->peek())) {
                return null;
            }

            $unescaped = "\0";
        } elseif (\ctype_digit($this->currentByte) || $this->currentByte === 'u') {
            return null;
        } else {
            // Any other character escapes to itself (NonEscapeCharacter in the JSON5 spec)
            $unescaped = $this->currentByte;
        }

        $this->next();

        return $unescaped;
    }

    /**
     * Skip an inline comment, assuming this is one.
     *
     * The current character should be the second / character in the // pair that begins this inline comment.
     * To finish the inline comment, we look for a newline or the end of the text.
     */
    private function inlineComment(): void
    {
        do {
            $this->next();
            if ($this->currentByte === "\n" || $this->currentByte === "\r") {
                $this->next();

                return;
            }
            if ($this->atUnicodeLineTerminator()) {
                return; // white() skips the line terminator itself
            }
        } while ($this->currentByte !== null);
    }

    /**
     * Skip a block comment, assuming this is one.
     *
     * The current character should be the * character in the /* pair that begins this block comment.
     * To finish the block comment, we look for an ending *​/ pair of characters,
     * but we also watch for the end of text before the comment is terminated.
     */
    private function blockComment(): void
    {
        do {
            $this->next();
            while ($this->currentByte === '*') {
                $this->nextOrFail('*');
                if ($this->currentByte === '/') {
                    $this->nextOrFail('/');

                    return;
                }
            }
        } while ($this->currentByte !== null);

        $this->throwSyntaxError('Unterminated block comment');
    }

    /**
     * Skip a comment, whether inline or block-level, assuming this is one.
     */
    private function comment(): void
    {
        // Comments always begin with a / character.
        $this->nextOrFail('/');

        if ($this->currentByte === '/') {
            $this->inlineComment();
        } elseif ($this->currentByte === '*') {
            $this->blockComment();
        } else {
            $this->throwSyntaxError('Unrecognized comment');
        }
    }

    /**
     * Skip whitespace and comments.
     *
     * Note that we're detecting comments by only a single / character.
     * This works since regular expressions are not valid JSON(5), but this will
     * break if there are other valid values that begin with a / character!
     */
    private function white(): void
    {
        while ($this->currentByte !== null) {
            if ($this->currentByte === '/') {
                $this->comment();
            } elseif (\preg_match('/^[ \t\r\n\v\f]/', $this->currentByte) === 1) {
                $this->next();
            } elseif ($this->atUnicodeLineTerminator()) {
                $this->at += 3;
                $this->currentByte = $this->getByte($this->at);
                $this->lineNumber++;
                $this->currentLineStartsAt = $this->at;
            } elseif ($this->currentByte < "\x80" || $this->match('/\G[\p{Zs}\x{FEFF}]+/u') === null) {
                // Besides the ASCII ones, JSON5 allows the byte order mark and any Unicode space separator
                return;
            }
        }
    }

    /**
     * Whether the current character is U+2028 (line separator) or U+2029 (paragraph separator).
     */
    private function atUnicodeLineTerminator(): bool
    {
        return $this->currentByte === "\xE2" && $this->peek() === "\x80" && \in_array($this->getByte($this->at + 2), ["\xA8", "\xA9"], true);
    }

    /**
     * Matches true, false, null, etc
     */
    private function word(): bool|float|null
    {
        switch ($this->currentByte) {
            case 't':
                $this->nextOrFail('t');
                $this->nextOrFail('r');
                $this->nextOrFail('u');
                $this->nextOrFail('e');
                return true;
            case 'f':
                $this->nextOrFail('f');
                $this->nextOrFail('a');
                $this->nextOrFail('l');
                $this->nextOrFail('s');
                $this->nextOrFail('e');
                return false;
            case 'n':
                $this->nextOrFail('n');
                $this->nextOrFail('u');
                $this->nextOrFail('l');
                $this->nextOrFail('l');
                return null;
            case 'I':
                $this->nextOrFail('I');
                $this->nextOrFail('n');
                $this->nextOrFail('f');
                $this->nextOrFail('i');
                $this->nextOrFail('n');
                $this->nextOrFail('i');
                $this->nextOrFail('t');
                $this->nextOrFail('y');
                return INF;
            case 'N':
                $this->nextOrFail('N');
                $this->nextOrFail('a');
                $this->nextOrFail('N');
                return NAN;
        }

        $this->throwSyntaxError('Unexpected ' . self::renderChar($this->currentChar()));
    }

    /**
     * @return list<mixed>
     */
    private function arr(): array
    {
        $arr = [];

        if (++$this->depth > $this->maxDepth) {
            $this->throwSyntaxError('Maximum stack depth exceeded');
        }

        $this->nextOrFail('[');
        $this->white();
        while ($this->currentByte !== null) {
            if ($this->currentByte === ']') {
                $this->nextOrFail(']');
                $this->depth--;
                return $arr; // Potentially empty array
            }
            // ES5 allows omitting elements in arrays, e.g. [,] and
            // [,null]. We don't allow this in JSON5.
            if ($this->currentByte === ',') {
                $this->throwSyntaxError('Missing array element');
            }

            $arr[] = $this->value();

            $this->white();
            // If there's no comma after this value, this needs to
            // be the end of the array.
            if ($this->currentByte !== ',') {
                $this->nextOrFail(']');
                $this->depth--;
                return $arr;
            }
            $this->nextOrFail(',');
            $this->white();
        }

        $this->throwSyntaxError('Invalid array');
    }

    /**
     * Parse an object value
     *
     * @return array<array-key, mixed>|\stdClass
     */
    private function obj(): array|\stdClass
    {
        $object = $this->associative ? [] : new \stdClass;

        if (++$this->depth > $this->maxDepth) {
            $this->throwSyntaxError('Maximum stack depth exceeded');
        }

        $this->nextOrFail('{');
        $this->white();
        while ($this->currentByte !== null) {
            if ($this->currentByte === '}') {
                $this->nextOrFail('}');
                $this->depth--;
                return $object; // Potentially empty object
            }

            // Keys can be unquoted. If they are, they need to be
            // valid JS identifiers.
            if ($this->currentByte === '"' || $this->currentByte === "'") {
                $key = $this->string();
            } else {
                $key = $this->identifier();
            }

            if (!$this->associative && \str_starts_with($key, "\0")) {
                $this->throwSyntaxError('The decoded property name is invalid');
            }

            $this->white();
            $this->nextOrFail(':');

            if ($this->associative) {
                $object[$key] = $this->value();
            } else {
                $object->{$key} = $this->value();
            }
            $this->white();
            // If there's no comma after this pair, this needs to be
            // the end of the object.
            if ($this->currentByte !== ',') {
                $this->nextOrFail('}');
                $this->depth--;
                return $object;
            }
            $this->nextOrFail(',');
            $this->white();
        }

        $this->throwSyntaxError('Invalid object');
    }

    /**
     * Parse a JSON value.
     *
     * It could be an object, an array, a string, a number,
     * or a word.
     */
    private function value(): mixed
    {
        $this->white();
        return match ($this->currentByte) {
            '{' => $this->obj(),
            '[' => $this->arr(),
            '"', "'" => $this->string(),
            '-', '+', '.' => $this->number(),
            default => \is_numeric($this->currentByte) ? $this->number() : $this->word(),
        };
    }

    /**
     * @throws SyntaxError
     *
     * @phpstan-return never
     */
    private function throwSyntaxErrorAt(int $at, string $message): void
    {
        $before = \substr($this->json, 0, $at);
        // Line breaks are counted the same way as in next()
        $lineNumber = 1 + (int) \preg_match_all('/\r\n?|\n/', $before);
        $lastLineLength = \strcspn(\strrev($before), "\r\n");
        $column = \mb_strlen(\substr($before, \strlen($before) - $lastLineLength)) + 1;

        throw new SyntaxError($message, $lineNumber, $column);
    }

    /**
     * @throws SyntaxError
     *
     * @phpstan-return never
     */
    private function throwSyntaxError(string $message): void
    {
        // Calculate the column number
        $str = \substr($this->json, $this->currentLineStartsAt, $this->at - $this->currentLineStartsAt);
        $column = \mb_strlen($str) + 1;

        throw new SyntaxError($message, $this->lineNumber, $column);
    }

    private static function renderChar(?string $chr): string
    {
        return $chr === null ? 'EOF' : "'" . $chr . "'";
    }

    private static function getEscapee(string $ch): ?string
    {
        return match ($ch) {
            "'" => "'",
            '"' => '"',
            '\\' => '\\',
            '/' => '/',
            "\n" => '',
            'b' => \chr(8),
            'f' => "\f",
            'n' => "\n",
            'r' => "\r",
            't' => "\t",
            'v' => "\v",
            default => null,
        };
    }
}
