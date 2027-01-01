<?php

declare(strict_types=1);

/*
 * The MIT License (MIT)
 *
 * Copyright (c) 2013 Jonathan Vollebregt (jnvsor@gmail.com), Rokas Šleinius (raveren@gmail.com)
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy of
 * this software and associated documentation files (the "Software"), to deal in
 * the Software without restriction, including without limitation the rights to
 * use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of
 * the Software, and to permit persons to whom the Software is furnished to do so,
 * subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS
 * FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR
 * COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER
 * IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN
 * CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
 */

namespace Kint\Test;

use Kint\CallBag;
use Kint\CallFinder;
use Kint\CallParameterBag;

/**
 * @coversNothing
 */
class CallFinderTest extends KintTestCase
{
    /**
     * @dataProvider sourceProvider
     *
     * @covers \Kint\CallFinder
     */
    public function testGetFunctionCalls(string $source, int $line, string|array $function, array $result)
    {
        $output = CallFinder::getFunctionCalls($source, $line, $function);

        $this->assertCount(\count($result), $output);

        foreach ($result as $index => $expected) {
            $this->assertEquals($expected, $output[$index]);
        }
    }

    public static function sourceProvider()
    {
        $data = [];

        $data['function'] = [
            '<?php

            !@+-~test($wat, $woot[$wat] + 4);
            ',
            'line' => 3,
            'function' => 'Test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$wat', '$wat', false, false),
                        new CallParameterBag('$woot[...] + 4', '$woot[$wat] + 4', true, false),
                    ],
                    modifiers: ['~', '-', '+', '@', '!'],
                ),
            ],
        ];

        $data['global function'] = [
            '<?php

            !@+-~\\test($var);
            ',
            'line' => 3,
            'function' => 'Test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$var', '$var', false, false),
                    ],
                    modifiers: ['~', '-', '+', '@', '!'],
                ),
            ],
        ];

        $data['static method'] = [
            '<?php

            !subspace\\C :: Method([], [ ], [ 1 ]);
            ',
            'line' => 3,
            'function' => ['namespace\\subspace\\c', 'method'],
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('[]', '[]', false, true),
                        new CallParameterBag('[]', '[ ]', false, true),
                        new CallParameterBag('[...]', '[ 1 ]', false, false),
                    ],
                    modifiers: ['!'],
                ),
            ],
        ];

        $data['static method global namespace'] = [
            '<?php

            !\\C :: Method(1, $b, $gamma);
            ',
            'line' => 3,
            'function' => ['c', 'method'],
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('1', '1', false, true),
                        new CallParameterBag('$b', '$b', false, false),
                        new CallParameterBag('$gamma', '$gamma', false, false),
                    ],
                    modifiers: ['!'],
                ),
            ],
        ];

        $data['static method wrong class'] = [
            '<?php

            !subspace\\C :: Method([], [ ], [ 1 ]);
            ',
            'line' => 3,
            'function' => ['namespace\\subspace\\d', 'method'],
            'result' => [],
        ];

        $data['static method no class'] = [
            '<?php

            Method($val);
            ',
            'line' => 3,
            'function' => ['namespace\\subspace\\d', 'method'],
            'result' => [],
        ];

        $data['multiple on one line'] = [
            '<?php

            !Test($val); @test([ ], $_SERVER["REMOTE_ADDR"]);
            ',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$val', '$val', false, false),
                    ],
                    modifiers: ['!'],
                ),
                new CallBag(
                    parameters: [
                        new CallParameterBag('[]', '[ ]', false, true),
                        new CallParameterBag('$_SERVER[...]', '$_SERVER["REMOTE_ADDR"]', false, false),
                    ],
                    modifiers: ['@'],
                ),
            ],
        ];

        $data['one on multiple lines start'] = [
            '<?php

            !c::method(
                // Wat,
                $val,
                $_SERVER[$val]
            );
            ',
            'line' => 3,
            'function' => ['namespace\\subspace\\C', 'Method'],
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$val', '$val', false, false),
                        new CallParameterBag('$_SERVER[...]', '$_SERVER[$val]', false, false),
                    ],
                    modifiers: ['!'],
                ),
            ],
        ];

        $data['one on multiple lines end'] = $data['one on multiple lines start'];
        $data['one on multiple lines end']['line'] = 6;
        if (KINT_PHP82) {
            $data['one on multiple lines end']['result'] = [];
        }

        $data['one on multiple lines mid'] = $data['one on multiple lines start'];
        $data['one on multiple lines mid']['line'] = 5;
        if (KINT_PHP82) {
            $data['one on multiple lines mid']['result'] = [];
        }

        $data['nested calls'] = [
            '<?php

            !test(
                @test($val),
                $_SERVER[$val]
            );
            ',
            'line' => 4,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('@test(...)', '@test($val)', false, false),
                        new CallParameterBag('$_SERVER[...]', '$_SERVER[$val]', false, false),
                    ],
                    modifiers: ['!'],
                ),
                new CallBag(
                    parameters: [
                        new CallParameterBag('$val', '$val', false, false),
                    ],
                    modifiers: ['@'],
                ),
            ],
        ];
        if (KINT_PHP82) {
            \array_shift($data['nested calls']['result']);
        }

        $data['nested calls, single matching line'] = $data['nested calls'];
        $data['nested calls, single matching line']['line'] = 5;
        if (KINT_PHP82) {
            $data['nested calls, single matching line']['result'] = [];
        } else {
            unset($data['nested calls, single matching line']['result'][1]);
        }

        $data['multiple line params'] = [
            '<?php

            test(
                $a /* mixed */ + /** in */ $b ?>comments<?php + // test
                $c
            );
            ',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            '$a + $b + $c',
                            '$a /* mixed */ + /** in */ $b ?>comments<?php + // test
                $c',
                            true,
                            false,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['space stripping'] = [
            '<?php

            test(  $var [ "key" ] +  /* test */  $var2  +$var3);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            '$var[...] + $var2 +$var3',
                            '$var [ "key" ] +  /* test */  $var2  +$var3',
                            true,
                            false,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['bstring types'] = [
            '<?php

            test(
                \'\',
                "",
                \'value\',
                "value",
                \'$value\',
                "$value",
                b\'\',
                b"",
                b\'value\',
                b"value",
                b\'$value\',
                b"$value",
            );',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag("''", "''", false, true),
                        new CallParameterBag('""', '""', false, true),
                        new CallParameterBag("'...'", "'value'", false, true),
                        new CallParameterBag('"..."', '"value"', false, true),
                        new CallParameterBag("'...'", "'\$value'", false, true),
                        new CallParameterBag('"..."', '"$value"', false, false),
                        new CallParameterBag("b''", "b''", false, true),
                        new CallParameterBag('b""', 'b""', false, true),
                        new CallParameterBag("b'...'", "b'value'", false, true),
                        new CallParameterBag('b"..."', 'b"value"', false, true),
                        new CallParameterBag("b'...'", "b'\$value'", false, true),
                        new CallParameterBag('b"..."', 'b"$value"', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['expressions'] = [
            '<?php

d(
    true?$_SERVER:array(),
    $x=1,
    $x+1,
    $x==1,
    $x-1,
    $x*1,
    $x/1,
    $x%1,
    $x++,
    $x--,
    $x**4,
    ~$x,
    $x instanceof bltest,
    !$x,
    $x%1,
    $_SERVER["HTTP_HOST"],
    $_SERVER[ "HTTP_HOST" ],
    $_SERVER [ "HTTP_HOST" ],
    [] + [],
    new DateTime(),
    clone $db,
    array(),
    array( ),
    "string",
    [],
    [ ],
    ((((((("woot"))))))),
    ((((((())))))),
    true,
    TRUE,
    false,
    fAlSe,
    null,
    NuLL,
    test::TEST,
    \\test::TEST,
    test :: TEST,
    \\test :: TEST
);',
            'line' => 3,
            'function' => 'd',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('true?$_SERVER:array()', 'true?$_SERVER:array()', true, false),
                        new CallParameterBag('$x=1', '$x=1', true, false),
                        new CallParameterBag('$x+1', '$x+1', true, false),
                        new CallParameterBag('$x==1', '$x==1', true, false),
                        new CallParameterBag('$x-1', '$x-1', true, false),
                        new CallParameterBag('$x*1', '$x*1', true, false),
                        new CallParameterBag('$x/1', '$x/1', true, false),
                        new CallParameterBag('$x%1', '$x%1', true, false),
                        new CallParameterBag('$x++', '$x++', true, false),
                        new CallParameterBag('$x--', '$x--', true, false),
                        new CallParameterBag('$x**4', '$x**4', true, false),
                        new CallParameterBag('~$x', '~$x', true, false),
                        new CallParameterBag('$x instanceof bltest', '$x instanceof bltest', true, false),
                        new CallParameterBag('!$x', '!$x', true, false),
                        new CallParameterBag('$x%1', '$x%1', true, false),
                        new CallParameterBag('$_SERVER[...]', '$_SERVER["HTTP_HOST"]', false, false),
                        new CallParameterBag('$_SERVER[...]', '$_SERVER[ "HTTP_HOST" ]', false, false),
                        new CallParameterBag('$_SERVER[...]', '$_SERVER [ "HTTP_HOST" ]', false, false),
                        new CallParameterBag('[] + []', '[] + []', true, false),
                        new CallParameterBag('new DateTime()', 'new DateTime()', !KINT_PHP84, false),
                        new CallParameterBag('clone $db', 'clone $db', true, false),
                        new CallParameterBag('array()', 'array()', false, true),
                        new CallParameterBag('array()', 'array( )', false, true),
                        new CallParameterBag('"..."', '"string"', false, true),
                        new CallParameterBag('[]', '[]', false, true),
                        new CallParameterBag('[]', '[ ]', false, true),
                        new CallParameterBag('(...)', '((((((("woot")))))))', false, false),
                        new CallParameterBag('(...)', '((((((()))))))', false, false),
                        new CallParameterBag('true', 'true', false, true),
                        new CallParameterBag('TRUE', 'TRUE', false, true),
                        new CallParameterBag('false', 'false', false, true),
                        new CallParameterBag('fAlSe', 'fAlSe', false, true),
                        new CallParameterBag('null', 'null', false, true),
                        new CallParameterBag('NuLL', 'NuLL', false, true),
                        new CallParameterBag('test::TEST', 'test::TEST', false, false),
                        new CallParameterBag('\\test::TEST', '\\test::TEST', false, false),
                        new CallParameterBag('test::TEST', 'test :: TEST', false, false),
                        new CallParameterBag('\\test::TEST', '\\test :: TEST', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['T_CURLY_OPEN in string'] = [
            '<?php

            test("string {$var} string");',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('"..."', '"string {$var} string"', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['T_DOLLAR_OPEN_CURLY_BRACES, T_STRING_VARNAME in string'] = [
            '<?php

            test("string ${var} string");',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('"..."', '"string ${var} string"', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['T_VARIABLE in string'] = [
            '<?php

            test("string $var string");',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('"..."', '"string $var string"', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['strange token preceding'] = [
            '<?php

            $x &=test($val);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$val', '$val', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['no real tokens following'] = [
            '<?php

            define("test", "woot");

            ?><?= test ?>',
            'line' => 5,
            'function' => 'test',
            'result' => [],
        ];

        $data['empty call'] = [
            '<?php

            test();',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [],
                    modifiers: [],
                ),
            ],
        ];

        $data['whitespace call'] = [
            '<?php

            test(
                // Nothing here, but multiple tokens
            );',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [],
                    modifiers: [],
                ),
            ],
        ];

        $data['non-function tokens'] = [
            '<?php

            echo test::test($a); $test2->test($b); test3::test; test($c);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$c', '$c', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['whitespace hell'] = [
            '<?php

            ! Kint :: dump ( $val ) ; ',
            'line' => 3,
            'function' => ['Kint', 'dump'],
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$val', '$val', false, false),
                    ],
                    modifiers: ['!'],
                ),
            ],
        ];

        $data['whitespace hell 2'] = [
            '<?php

            + dump ( $val ) ; ',
            'line' => 3,
            'function' => 'dump',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$val', '$val', false, false),
                    ],
                    modifiers: ['+'],
                ),
            ],
        ];

        $data['realtoken tweaking'] = [
            '<?php

            d((function () { return "woot"; })());',
            'line' => 3,
            'function' => 'd',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            '(...)()',
                            '(function () { return "woot"; })()',
                            false,
                            false,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['namespaced function'] = [
            '<?php

            X\\Y\\test($a, $b);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$a', '$a', false, false),
                        new CallParameterBag('$b', '$b', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['namespaced method'] = [
            '<?php

            X\\Y::test($a, $b);',
            'line' => 3,
            'function' => ['X\\Y', 'test'],
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$a', '$a', false, false),
                        new CallParameterBag('$b', '$b', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['arg expansion'] = [
            '<?php

            test($args, ...$args);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$args', '$args', false, false),
                        new CallParameterBag('...$args', '...$args', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['obj property'] = [
            '<?php

            test($args->prop);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$args->prop', '$args->prop', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['obj property complex'] = [
            '<?php

            test($args->{$propname});',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$args->{...}', '$args->{$propname}', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['inline closure'] = [
            '<?php

            test(function ($a) { return $a * 2; });',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            'function (...) {...}',
                            'function ($a) { return $a * 2; }',
                            true,
                            false,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['inline closure with use'] = [
            '<?php

test(function ($a) use ($b)    {
    return $a * 2;
});',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            'function (...) use (...) {...}',
                            'function ($a) use ($b)    {
    return $a * 2;
}',
                            true,
                            false,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['unreadable classname'] = [
            '<?php

            __CLASS__::test($a);',
            'line' => 3,
            'function' => ['testclass', 'test'],
            'result' => [],
        ];

        $data['trailing comma'] = [
            '<?php

            test(
                $a,
                $b,
            );',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$a', '$a', false, false),
                        new CallParameterBag('$b', '$b', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['arrow closure'] = [
            '<?php

            test(fn ($a) => $a * $b);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('fn (...) => $a * $b', 'fn ($a) => $a * $b', true, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['null_assign_op'] = [
            '<?php

            test($a ??= "1234");',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$a ??= "..."', '$a ??= "1234"', true, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['nested arrow closure'] = [
            '<?php

            test(fn($t) => test($t));',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('fn(...) => test(...)', 'fn($t) => test($t)', true, false),
                    ],
                    modifiers: [],
                ),
                new CallBag(
                    parameters: [
                        new CallParameterBag('$t', '$t', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['heredoc'] = [
            '<?php

test(<<<EOF
    test $var text
    EOF
);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            '"..."',
                            '<<<EOF
    test $var text
    EOF',
                            true,
                            true,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['nowdoc'] = [
            '<?php

test(<<<\'EOF\'
    test $var text
    EOF
);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            "'...'",
                            '<<<\'EOF\'
    test $var text
    EOF',
                            true,
                            true,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['nowdoc whitespace'] = [
            '<?php

test(<<< \'EOF\'
    test $var text
    EOF
);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            "'...'",
                            '<<< \'EOF\'
    test $var text
    EOF',
                            true,
                            true,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['nested heredoc'] = [
            '<?php

test($array[<<<EOF
    test $var text
    EOF]
);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            '$array[...]',
                            '$array[<<<EOF
    test $var text
    EOF]',
                            false,
                            false,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['concat heredoc'] = [
            '<?php

test(<<<EOF
    test $var text
    EOF . <<<EOF2
    test $var text
    EOF2
);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            '"..." . "..."',
                            '<<<EOF
    test $var text
    EOF . <<<EOF2
    test $var text
    EOF2',
                            true,
                            false,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['attributes'] = [
            '<?php

            test(new #[TestAttribute] class {});',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            'new #[...] class {}',
                            'new #[TestAttribute] class {}',
                            !KINT_PHP84,
                            false,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['nested attributes'] = [
            '<?php

            test(new #[TestAttribute(#[TestAttributeChild])] class {});',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            'new #[...] class {}',
                            'new #[TestAttribute(#[TestAttributeChild])] class {}',
                            !KINT_PHP84,
                            false,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['nullsafe obj property'] = [
            '<?php

            test($args?->prop);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$args?->prop', '$args?->prop', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['match'] = [
            '<?php

            test(match ($a) { 0 => false, default => true });',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag(
                            'match (...) {...}',
                            'match ($a) { 0 => false, default => true }',
                            true,
                            false,
                        ),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['named params'] = [
            '<?php

            test(abc(paramName: $value));',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('abc(...)', 'abc(paramName: $value)', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        $data['named params in helper'] = [
            '<?php

            +test(data: $value);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [],
                    modifiers: ['+'],
                ),
            ],
        ];

        $data['mixed named params and ternary in helper'] = [
            '<?php

            -test($a ? $b : $c, data: $value);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [],
                    modifiers: ['-'],
                ),
            ],
        ];

        $data['ignore firstclass callables'] = [
            '<?php

            $x = test(...); test($a);',
            'line' => 3,
            'function' => 'test',
            'result' => [
                new CallBag(
                    parameters: [
                        new CallParameterBag('$a', '$a', false, false),
                    ],
                    modifiers: [],
                ),
            ],
        ];

        if (KINT_PHP82) {
            $data['dnf types'] = [
                '<?php

                test(function ((A & B) | C | null $test) {});',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag(
                                'function (...) {}',
                                'function ((A & B) | C | null $test) {}',
                                true,
                                false,
                            ),
                        ],
                        modifiers: [],
                    ),
                ],
            ];
        }

        if (KINT_PHP83) {
            $data['dynamic class constant'] = [
                '<?php

                test(ABC::{$name});',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('ABC::{...}', 'ABC::{$name}', false, false),
                        ],
                        modifiers: [],
                    ),
                ],
            ];
        }

        if (KINT_PHP84) {
            $data['call from property hook'] = [
                '<?php

                class TestClass {
                    public private(set) string $test_property {
                        set (string $value) {
                            test("Setter called:", $value);
                            $this->test_property = $value;
                        }

                        get => $this->test_property;
                    }
                }',
                'line' => 6,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('"..."', '"Setter called:"', false, true),
                            new CallParameterBag('$value', '$value', false, false),
                        ],
                        modifiers: [],
                    ),
                ],
            ];

            $data['new without parens call'] = [
                '<?php

                new X()->y($value);',
                'line' => 3,
                'function' => ['X', 'y'],
                'result' => [],
            ];

            $data['call on new without parens'] = [
                '<?php

                test(new X($v1)->y);',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('new X(...)->y', 'new X($v1)->y', false, false),
                        ],
                        modifiers: [],
                    ),
                ],
            ];

            $data['call on new without parens no calls'] = [
                '<?php

                test(new     X);',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('new X', 'new     X', false, false, true),
                        ],
                        modifiers: [],
                    ),
                ],
            ];

            $data['call on new without parens expression classname'] = [
                '<?php

                test(new ("X"));',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('new (...)', 'new ("X")', false, false, true),
                        ],
                        modifiers: [],
                    ),
                ],
            ];

            $data['call on new without parens variable classname'] = [
                '<?php

                test(new $x);',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('new $x', 'new $x', false, false, true),
                        ],
                        modifiers: [],
                    ),
                ],
            ];

            $data['call on new without parens junk before new'] = [
                '<?php

                test(/*test*/new $x);',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('new $x', 'new $x', false, false, true),
                        ],
                        modifiers: [],
                    ),
                ],
            ];
        }

        if (KINT_PHP85) {
            $data['call on pipes'] = [
                '<?php

                test($x |> y(...));',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('$x |> y(...)', '$x |> y(...)', true, false),
                        ],
                        modifiers: [],
                    ),
                ],
            ];

            $data['call in pipes'] = [
                '<?php

                $x = $x |> test(...) |> (fn($x) => test($x));',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('$x', '$x', false, false),
                        ],
                        modifiers: [],
                    ),
                ],
            ];

            $data['call in pipes multiline'] = [
                '<?php

                $x = $x
                  |> test(...)
                  |> (fn($x) => test($x));',
                'line' => 5,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('$x', '$x', false, false),
                        ],
                        modifiers: [],
                    ),
                ],
            ];

            $data['call in pipes multiline closure'] = [
                '<?php

                $x = $x
                  |> test(...)
                  |> (fn($x) => test($x));',
                'line' => 4,
                'function' => 'test',
                'result' => [],
            ];

            $data['clone with'] = [
                '<?php

                test(clone ($x, ["a" => "b"]));',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag(
                                'clone (...)',
                                'clone ($x, ["a" => "b"])',
                                false,
                                false,
                            ),
                        ],
                        modifiers: [],
                    ),
                ],
            ];
        }

        if (KINT_PHP86) {
            $data['ignore pfa assignment'] = [
                '<?php

                $x = test(?, "b");test("a", "b");',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('"..."', '"a"', false, true),
                            new CallParameterBag('"..."', '"b"', false, true),
                        ],
                        modifiers: [],
                    ),
                ],
            ];

            $data['ignore variadic pfa assignment'] = [
                '<?php

                $x = test("a", ...);test("a", "b");',
                'line' => 3,
                'function' => 'test',
                'result' => [
                    new CallBag(
                        parameters: [
                            new CallParameterBag('"..."', '"a"', false, true),
                            new CallParameterBag('"..."', '"b"', false, true),
                        ],
                        modifiers: [],
                    ),
                ],
            ];
        }

        return $data;
    }
}
