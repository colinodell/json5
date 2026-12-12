<?php

/*
 * This file is part of the colinodell/json5 package.
 *
 * (c) Colin O'Dell <colinodell@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ColinODell\Json5\Test\Functional;

use ColinODell\Json5\SyntaxError;
use PHPUnit\Framework\TestCase;

/**
 * Covers the regex-driven parts of the decoder: identifiers, numbers and \u escape runs.
 */
class MatchTest extends TestCase
{
    /**
     * @dataProvider dataForTestDecoding
     */
    public function testDecoding(string $json, $expected)
    {
        $this->assertSame($expected, json5_decode($json, true));
    }

    public function dataForTestDecoding()
    {
        return [
            'identifier at EOF of object'        => ['{abc:1}', ['abc' => 1]],
            'identifier with escape'             => ['{\u0061b: 1}', ['ab' => 1]],
            'identifier with unicode'            => ['{ünïcödé: 1}', ['ünïcödé' => 1]],
            'identifiers on separate lines'      => ["{a: 1,\nb: 2,\r\nc: 3}", ['a' => 1, 'b' => 2, 'c' => 3]],
            'decimal and exponent'               => ['[1.5e3, .5, 5., +1, 1E-2, 1e+2]', [1500.0, 0.5, 5.0, 1, 0.01, 100.0]],
            'hex'                                => ['[0xFF, -0x10, 0Xab]', [255, -16, 171]],
            'hex at EOF'                         => ['0x1F', 31],
            'number at EOF'                      => ['12.5', 12.5],
            'number before newline'              => ["[1\n,2]", [1, 2]],
            'unicode escape run'                 => ['"\u0041\u0042x"', 'ABx'],
            'unicode escape run at end of string' => ['"x\u0041\u0042"', 'xAB'],
            'unicode escape surrogate pair'      => ['"\uD83D\uDE00"', "\u{1F600}"],
            'invalid UTF-8 on a later line'      => ["{a:\n \"\xff\"}", ['a' => "\xff"]],
            'invalid UTF-8 before identifier'    => ["{\"x\": \"\xff\",\nb: 1}", ['x' => "\xff", 'b' => 1]],
        ];
    }

    public function testInvalidUtf8OnSameLineAsIdentifier()
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Bad identifier as unquoted key');

        json5_decode("{a: \"\xff\"}");
    }

    public function testBadHexNumber()
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Bad hex number');

        json5_decode('0xZZ');
    }
}
