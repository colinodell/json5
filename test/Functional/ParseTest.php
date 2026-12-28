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

namespace ColinODell\Json5\Test\Functional;

use ColinODell\Json5\Json5Decoder;
use ColinODell\Json5\SyntaxError;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

class ParseTest extends TestCase
{
    /**
     * @param string $json
     *
     * @dataProvider dataForTestJsonParsing
     */
    public function testJsonParsing($json)
    {
        $this->assertEquals(json_decode($json), Json5Decoder::decode($json));
        $this->assertSame(json_decode($json, true), Json5Decoder::decode($json, true));
    }

    /**
     * @return array
     */
    public function dataForTestJsonParsing()
    {
        $finder = new Finder();
        $finder->files()->in(__DIR__.'/data/*')->name('*.json');

        $tests = array();
        foreach ($finder as $file) {
            $tests[] = array(file_get_contents($file));
        }

        return $tests;
    }

    /**
     * @param string      $json
     * @param int         $flags
     * @param string      $expected
     * @param string|null $expectedAssoc
     *
     * @dataProvider dataForTestJson5Parsing
     */
    public function testJson5Parsing($json, $flags, $expected, $expectedAssoc = null)
    {
        $this->assertSame($expected, serialize(Json5Decoder::decode($json, false, 512, $flags)));

        if ($expectedAssoc !== null) {
            $this->assertSame($expectedAssoc, serialize(Json5Decoder::decode($json, true, 512, $flags)));
        }
    }

    /**
     * @return array
     */
    public function dataForTestJson5Parsing()
    {
        $finder = new Finder();
        $finder->files()->in(__DIR__.'/data/*')->name('*.json5');

        $tests = array();
        foreach ($finder as $file) {
            $data = explode('////////// EXPECTED OUTPUT: //////////', file_get_contents($file));
            $firstLine = preg_split('#\r?\n#', $data[0], 0)[0];
            if (str_starts_with($firstLine, '//@flags:')) {
                $flags = eval('return ' . trim(substr($firstLine, strlen('//@flags:'))) . ';');
            } else {
                $flags = 0;
            }

            $tests[$file->getFilename()] = array(
                $data[0],
                $flags,
                trim($data[1]),
                isset($data[2]) ? trim($data[2]) : null,
            );
        }

        return $tests;
    }

    /**
     * @param string $json
     *
     * @dataProvider dataForTestValidES5DisallowedByJson5
     */
    public function testValidES5DisallowedByJson5($json)
    {
        $this->expectException(SyntaxError::class);

        Json5Decoder::decode($json);
    }

    /**
     * @return array
     */
    public function dataForTestValidES5DisallowedByJson5()
    {
        $finder = new Finder();
        $finder->files()->in(__DIR__.'/data/*')->name('*.js');

        $tests = array();
        foreach ($finder as $file) {
            $tests[] = array(file_get_contents($file));
        }

        return $tests;
    }

    /**
     * @param string $json
     * @param array  $expectedError
     *
     * @dataProvider dataForTestInvalidES5WhichIsAlsoInvalidJson5
     */
    public function testInvalidES5WhichIsAlsoInvalidJson5($json, $expectedError)
    {
        try {
            Json5Decoder::decode($json);
            $this->fail('Invalid ES5/JSON5 should fail');
        } catch (SyntaxError $e) {
            if ($expectedError !== null) {
                $this->assertEquals($expectedError['lineNumber'], $e->getLineNumber());
                $this->assertEquals($expectedError['columnNumber'], $e->getColumn());
                $this->assertStringStartsWith($expectedError['message'], $e->getMessage());
            }

            return $this->assertTrue(true);
        }

        $this->fail('Invalid ES5/JSON5 should fail');
    }

    /**
     * @return array
     */
    public function dataForTestInvalidES5WhichIsAlsoInvalidJson5()
    {
        $finder = new Finder();
        $finder->files()->in(__DIR__.'/data/*')->name('*.txt');

        $tests = array();
        foreach ($finder as $file) {
            $tests[$file->getFilename()] = array(
                file_get_contents($file),
                $this->getErrorSpec($file),
            );
        }

        return $tests;
    }

    public function testNaNWithSign()
    {
        $this->assertTrue(is_nan(Json5Decoder::decode('+NaN')));
    }

    public function testBadNumberStartingWithN()
    {
        $this->expectException(SyntaxError::class);

        Json5Decoder::decode('NotANumber');
    }

    public function testBadNumberStartingWithI()
    {
        $this->expectException(SyntaxError::class);

        Json5Decoder::decode('+Indigo');
    }

    /**
     * @dataProvider dataForTestMalformedUtf8IsRejected
     */
    public function testMalformedUtf8IsRejected(string $json, int $line, int $column)
    {
        try {
            Json5Decoder::decode($json);
            $this->fail('Should have thrown a syntax error');
        } catch (SyntaxError $e) {
            $this->assertStringStartsWith('Malformed UTF-8 characters', $e->getMessage());
            $this->assertSame($line, $e->getLineNumber());
            $this->assertSame($column, $e->getColumn());
        }
    }

    public function dataForTestMalformedUtf8IsRejected()
    {
        return [
            'ISO-8859-1 non-breaking space' => [chr(0xA0) . ' 3 ', 1, 1],
            'invalid byte in a string'      => ["{a: \"\xff\"}", 1, 6],
            'after multi-byte characters'   => ["\"éé\xff\"", 1, 4],
            'on a later line'               => ["{a:\r\n \"\xff\"}", 2, 3],
            'after a lone CR'               => ["[1,\r\xff]", 2, 1],
            'truncated sequence'            => ["\"\xC3\"", 1, 2],
            'overlong encoding'             => ["\"\xC0\xAF\"", 1, 2],
            'UTF-16 surrogate'              => ["\"\xED\xA0\x80\"", 1, 2],
            'beyond U+10FFFF'               => ["\"\xF4\x90\x80\x80\"", 1, 2],
            'past a 64 KiB boundary'        => [str_repeat(' ', 65535) . "\xE2\x82\xAC\xff", 1, 65537],
        ];
    }

    /**
     * @dataProvider dataForTestEscapeSequences
     */
    public function testEscapeSequences(string $json5, string $expected)
    {
        $this->assertSame($expected, Json5Decoder::decode($json5));
    }

    public function dataForTestEscapeSequences(): array
    {
        return [
            'null character' => ["'\\0'", "\0"],
            'null character before a non-digit' => ["'a\\0b'", "a\0b"],
            'vertical tab' => ["'\\v'", "\v"],
            'hex escape' => ["'\\x41'", 'A'],
            'hex escape above 0x7F' => ["'\\xe9'", 'é'],
            'consecutive hex escapes' => ["'\\x41\\x42\\x43'", 'ABC'],
            'non-escape character' => ["'\\a\\q\\Z'", 'aqZ'],
            'escaped multibyte character' => ["'\\é'", 'é'],
            'escaped line separator' => ["'a\\\u{2028}b'", 'ab'],
            'escaped paragraph separator' => ["'a\\\u{2029}b'", 'ab'],
        ];
    }

    /**
     * @dataProvider dataForTestInvalidEscapeSequences
     */
    public function testInvalidEscapeSequences(string $json5)
    {
        $this->expectException(SyntaxError::class);

        Json5Decoder::decode($json5);
    }

    public function dataForTestInvalidEscapeSequences(): array
    {
        return [
            'null character before a digit' => ["'\\01'"],
            'decimal digit' => ["'\\1'"],
            'short hex escape' => ["'\\x4'"],
            'hex escape at end of input' => ["'\\x4"],
            'non-hex escape' => ["'\\xZZ'"],
            'short unicode escape' => ["'\\u004'"],
            'backslash at end of input' => ["'\\"],
        ];
    }

    /**
     * @dataProvider dataForTestUnescapedLineTerminatorInString
     */
    public function testUnescapedLineTerminatorInString(string $json5, int $line, int $column)
    {
        try {
            Json5Decoder::decode($json5);
            $this->fail('Exception should have been thrown');
        } catch (SyntaxError $e) {
            $this->assertStringStartsWith('Bad string', $e->getMessage());
            $this->assertSame($line, $e->getLineNumber());
            $this->assertSame($column, $e->getColumn());
        }
    }

    public function dataForTestUnescapedLineTerminatorInString(): array
    {
        return [
            'line feed' => ["'foo\nbar'", 1, 5],
            'carriage return' => ["'foo\rbar'", 1, 5],
            'carriage return line feed' => ["'foo\r\nbar'", 1, 5],
            'carriage return in double quotes' => ["\"foo\rbar\"", 1, 5],
            'carriage return in a quoted key' => ["{'k\r': 1}", 1, 4],
            'carriage return after a line continuation' => ["'a\\\n\rb'", 2, 1],
        ];
    }

    public function testUnescapedLineAndParagraphSeparatorsInString()
    {
        $this->assertSame("a\u{2028}b\u{2029}c", Json5Decoder::decode("'a\u{2028}b\u{2029}c'"));
    }

    /**
     * @dataProvider dataForTestUnicodeWhitespace
     */
    public function testUnicodeWhitespace(string $json5)
    {
        $this->assertSame(['a' => [1, 2]], Json5Decoder::decode($json5, true));
    }

    public function dataForTestUnicodeWhitespace(): array
    {
        return [
            'byte order mark before JSON' => ["\u{FEFF}{\"a\": [1, 2]}"],
            'byte order mark before a comment' => ["\u{FEFF}// comment\n{a: [1, 2]}"],
            'non-breaking space' => ["{\u{A0}a: [1,\u{A0}2]}"],
            'space separators' => ["{\u{2003}a\u{3000}: [1,\u{202F}\u{1680}2]}"],
            'line separator' => ["{a:\u{2028}[1, 2]}\u{2028}"],
            'paragraph separator' => ["{a:\u{2029}[1, 2]}\u{2029}"],
            'line separator ending a comment' => ["{a: [1, // one\u{2028}2]}"],
            'paragraph separator ending a comment' => ["{a: [1, // one\u{2029}2]}"],
        ];
    }

    /**
     * @dataProvider dataForTestErrorPositionAfterUnicodeWhitespace
     */
    public function testErrorPositionAfterUnicodeWhitespace(string $json5, int $line, int $column)
    {
        try {
            Json5Decoder::decode($json5);
            $this->fail('Exception should have been thrown');
        } catch (SyntaxError $e) {
            $this->assertSame($line, $e->getLineNumber());
            $this->assertSame($column, $e->getColumn());
        }
    }

    public function dataForTestErrorPositionAfterUnicodeWhitespace(): array
    {
        return [
            'space separator' => ["[1,\u{2003}?]", 1, 5],
            'line separator' => ["[1,\u{2028} ?]", 2, 2],
            'line separator ending a comment' => ["[1, // one\u{2028} ?]", 2, 2],
            'zero-width space is not whitespace' => ["[1,\u{200B}2]", 1, 4],
        ];
    }

    /**
     * @dataProvider dataForTestValidEscapesInUnquotedKey
     */
    public function testValidEscapesInUnquotedKey(string $json5, string $expectedKey)
    {
        $this->assertSame([$expectedKey => 1], Json5Decoder::decode($json5, true));
    }

    public function dataForTestValidEscapesInUnquotedKey(): array
    {
        return [
            'letters' => ['{\\u0061b: 1}', 'ab'],
            'dollar sign' => ['{\\u0024a: 1}', '$a'],
            'underscore' => ['{\\u005Fa: 1}', '_a'],
            'digit after the start' => ['{a\\u0031: 1}', 'a1'],
            'zero-width non-joiner after the start' => ['{a\\u200Cb: 1}', "a\u{200C}b"],
            'supplementary-plane letter' => ['{\\uD801\\uDC00: 1}', "\u{10400}"],
        ];
    }

    /**
     * @dataProvider dataForTestInvalidEscapesInUnquotedKey
     */
    public function testInvalidEscapesInUnquotedKey(string $json5)
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Bad identifier as unquoted key');

        Json5Decoder::decode($json5, true);
    }

    public function dataForTestInvalidEscapesInUnquotedKey(): array
    {
        return [
            'space' => ['{a\\u0020b: 1}'],
            'NUL' => ['{\\u0000a: 1}'],
            'hyphen' => ['{a\\u002Db: 1}'],
            'digit at the start' => ['{\\u0031a: 1}'],
            'zero-width non-joiner at the start' => ['{\\u200Ca: 1}'],
            'emoji' => ['{\\uD83D\\uDE00: 1}'],
        ];
    }

    /**
     * @dataProvider dataForTestUnpairedSurrogateInUnquotedKey
     */
    public function testUnpairedSurrogateInUnquotedKey(string $json5, int $column)
    {
        try {
            Json5Decoder::decode($json5);
            $this->fail('Exception should have been thrown');
        } catch (SyntaxError $e) {
            $this->assertStringStartsWith('Single unpaired UTF-16 surrogate', $e->getMessage());
            $this->assertSame(1, $e->getLineNumber());
            $this->assertSame($column, $e->getColumn());
        }
    }

    public function dataForTestUnpairedSurrogateInUnquotedKey(): array
    {
        return [
            'high surrogate' => ['{a\\uD800: 1}', 9],
            'low surrogate' => ['{\\uDC00a: 1}', 9],
            'mid-identifier' => ['{a\\uD83Db: 1}', 10],
        ];
    }

    /**
     * @dataProvider dataForTestHexadecimal
     */
    public function testHexadecimal(string $json5, int $flags, int|float $expected)
    {
        $this->assertSame($expected, Json5Decoder::decode($json5, false, 512, $flags));
    }

    public function dataForTestHexadecimal(): array
    {
        return [
            'positive sign' => ['+0xFF', 0, 255],
            'negative' => ['-0xFF', 0, -255],
            'negative zero' => ['-0x0', 0, 0],
            'largest int' => ['0x' . \dechex(\PHP_INT_MAX), 0, \PHP_INT_MAX],
            'smallest int' => ['-0x' . \dechex(\PHP_INT_MIN), 0, \PHP_INT_MIN],
            'smallest int with leading zeros' => ['-0x00' . \dechex(\PHP_INT_MIN), 0, \PHP_INT_MIN],
            'just below the smallest int' => ['-0x1' . \str_repeat('0', \PHP_INT_SIZE * 2), 0, 2 * (float) \PHP_INT_MIN],
            'large positive' => ['0xFFFFFFFFFFFFFFFF', 0, 18446744073709551615.0],
            'large negative' => ['-0xFFFFFFFFFFFFFFFF', 0, -18446744073709551615.0],
            'large with JSON_BIGINT_AS_STRING' => ['0xFFFFFFFFFFFFFFFF', \JSON_BIGINT_AS_STRING, 18446744073709551615.0],
        ];
    }

    public function testHexadecimalOverflowingToInfinity()
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Bad number');

        Json5Decoder::decode('0x' . str_repeat('F', 300));
    }

    /**
     * @dataProvider dataForTestTrailingZeroAfterValue
     */
    public function testTrailingZeroAfterValue(string $json5)
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Syntax error');

        Json5Decoder::decode($json5);
    }

    public function dataForTestTrailingZeroAfterValue(): array
    {
        return [
            'number' => ['1 0'],
            'array' => ['[1] 0'],
            'object' => ['{a: 1}0'],
            'string' => ["'a'0"],
        ];
    }

    /**
     * @dataProvider dataForTestNulAtStartOfKey
     */
    public function testNulAtStartOfKeyInObjectMode(string $json5)
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('The decoded property name is invalid');

        Json5Decoder::decode($json5);
    }

    /**
     * @dataProvider dataForTestNulAtStartOfKey
     */
    public function testNulAtStartOfKeyInAssociativeMode(string $json5)
    {
        $this->assertSame(["\0a" => 1], Json5Decoder::decode($json5, true));
    }

    public function dataForTestNulAtStartOfKey(): array
    {
        return [
            'quoted key' => ["{'\\u0000a': 1}"],
            'double-quoted key' => ['{"\\u0000a": 1}'],
        ];
    }

    /**
     * @dataProvider dataForTestErrorPositionAfterLineContinuation
     */
    public function testErrorPositionAfterLineContinuation(string $json5)
    {
        try {
            Json5Decoder::decode($json5);
            $this->fail('Exception should have been thrown');
        } catch (SyntaxError $e) {
            $this->assertSame(2, $e->getLineNumber());
            $this->assertSame(4, $e->getColumn());
        }
    }

    public function dataForTestErrorPositionAfterLineContinuation(): array
    {
        return [
            'line feed' => ["'a\\\nb' x"],
            'carriage return' => ["'a\\\rb' x"],
            'carriage return line feed' => ["'a\\\r\nb' x"],
            'line separator' => ["'a\\\u{2028}b' x"],
            'paragraph separator' => ["'a\\\u{2029}b' x"],
        ];
    }

    public function testNonBreakingSpaceInUTF8()
    {
        $this->assertSame(3, Json5Decoder::decode(chr(0xC2) . chr(0xA0) . ' 3 '));
    }

    public function testExceptionType()
    {
        try {
            Json5Decoder::decode('{');
            $this->fail('Exception should have been thrown');
        } catch (\Exception $ex) {
            $this->assertTrue(is_subclass_of($ex, 'JsonException'));
            $this->assertSame('ColinODell\\Json5\\SyntaxError', get_class($ex));
        }
    }

    public function testFunctionAlias()
    {
        $json = json_encode(['hello' => 'world']);
        $this->assertEquals(Json5Decoder::decode($json, true), json5_decode($json, true));
    }

    /**
     * Regression: Parsing JSON5 always throws JsonException when JSON_THROW_ON_ERROR is set by the caller
     *
     * @see https://github.com/colinodell/json5/issues/15
     */
    public function testExceptionShouldNotBeThrownOnValidJSON5()
    {
        $ret = Json5Decoder::decode('"foo" // simple string with a comment', false, 512, JSON_THROW_ON_ERROR);

        $this->assertEquals('foo', $ret);
    }

    private function getErrorSpec($file)
    {
        $errorSpec = str_replace('.txt', '.errorSpec', $file);
        if (!file_exists($errorSpec)) {
            return null;
        }

        $spec = json_decode(file_get_contents($errorSpec), true);

        return $spec;
    }
}
