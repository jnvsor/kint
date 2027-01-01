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
use Kint\CallInfoBag;

/**
 * @coversNothing
 */
class CallInfoBagTest extends KintTestCase
{
    /**
     * @covers \Kint\CallInfoBag::__construct
     */
    public function testConstruct()
    {
        $t = [['function' => 'a'], ['function' => 'b']];
        $c = new CallBag([], []);
        $b = new CallInfoBag($t, ['function' => 'a'], ['function' => 'b'], $c);
        $this->assertSame($t, $b->trace);
        $this->assertSame('a', $b->caller['function']);
        $this->assertSame('b', $b->callee['function']);
        $this->assertSame($c, $b->call);
    }

    /**
     * @covers \Kint\CallInfoBag::hasModifier
     */
    public function testHasModifier()
    {
        $c = new CallBag([], ['@']);
        $b = new CallInfoBag([], call: $c);
        $this->assertFalse($b->hasModifier('!'));
        $this->assertTrue($b->hasModifier('@'));
    }
}
