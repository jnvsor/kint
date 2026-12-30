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

namespace Kint\Parser;

use Kint\Value\AbstractValue;
use Kint\Value\Context\BaseContext;
use Kint\Value\Context\ContextInterface;
use Kint\Value\FixedWidthValue;
use Kint\Value\Representation\ContainerRepresentation;
use Kint\Value\Representation\ProfileRepresentation;
use Kint\Value\Representation\ValueRepresentation;

/**
 * @psalm-api
 *
 * @psalm-implements PluginBeginInterface<mixed>
 * @psalm-implements PluginCompleteInterface<mixed>
 */
class ProfilePlugin extends AbstractPlugin implements PluginBeginInterface, PluginCompleteInterface
{
    /** @psalm-var array<int, int> */
    protected array $instance_counts = [];
    /** @psalm-var array<int, int> */
    protected array $instance_complexity = [];
    /** @psalm-var array<int, int> */
    protected array $instance_count_stack = [];
    /** @psalm-var array<class-string, int> */
    protected array $class_complexity = [];
    /** @psalm-var array<class-string, int> */
    protected array $class_count_stack = [];

    public function getTypes(): array
    {
        return ['string', 'object', 'array', 'integer', 'double', 'resource'];
    }

    public function getTriggers(): int
    {
        return Parser::TRIGGER_BEGIN | Parser::TRIGGER_COMPLETE | Parser::TRIGGER_LAZY;
    }

    public function parseBegin(mixed &$var, ContextInterface $c): ?AbstractValue
    {
        if (0 === $c->getDepth()) {
            $this->instance_counts = [];
            $this->instance_complexity = [];
            $this->instance_count_stack = [];
            $this->class_complexity = [];
            $this->class_count_stack = [];
        }

        if (\is_object($var)) {
            $id = \spl_object_id($var);
            $this->instance_counts[$id] ??= 0;
            $this->instance_complexity[$id] ??= 0;
            $this->instance_count_stack[$id] ??= 0;

            if (0 === $this->instance_count_stack[$id]) {
                foreach (\class_parents($var) as $class) {
                    $this->class_count_stack[$class] ??= 0;
                    ++$this->class_count_stack[$class];
                }

                foreach (\class_implements($var) as $iface) {
                    $this->class_count_stack[$iface] ??= 0;
                    ++$this->class_count_stack[$iface];
                }
            }

            ++$this->instance_count_stack[$id];
        }

        return null;
    }

    public function parseComplete(mixed &$var, AbstractValue $v, int $trigger): AbstractValue
    {
        if (\is_object($var)) {
            $spl_id = \spl_object_id($var);
            $class = \get_class($var);

            --$this->instance_count_stack[$spl_id];

            if (0 === $this->instance_count_stack[$spl_id]) {
                foreach (\class_parents($var) as $class) {
                    --$this->class_count_stack[$class];
                }

                foreach (\class_implements($var) as $iface) {
                    --$this->class_count_stack[$iface];
                }
            }
        }

        // Don't check subs if we're in recursion or array limit
        if (~$trigger & Parser::TRIGGER_SUCCESS) {
            return $v;
        }

        $sub_complexity = 1;

        foreach ($v->getRepresentations() as $rep) {
            if ($rep instanceof ContainerRepresentation) {
                foreach ($rep->getContents() as $value) {
                    $profile = $value->getRepresentation('profiling');
                    $sub_complexity += $profile instanceof ProfileRepresentation ? $profile->complexity : 1;
                }
            } elseif ($rep instanceof ValueRepresentation) {
                $value = $rep->getValue();
                $profile = $value->getRepresentation('profiling');
                $sub_complexity += $profile instanceof ProfileRepresentation ? $profile->complexity : 1;
            } else {
                ++$sub_complexity;
            }
        }

        if (\is_object($var)) {
            ++$this->instance_counts[$spl_id];
            if (0 === $this->instance_count_stack[$spl_id]) {
                $this->instance_complexity[$spl_id] += $sub_complexity;

                $this->class_complexity[$class] ??= 0;
                $this->class_complexity[$class] += $sub_complexity;

                foreach (\class_parents($var) as $class) {
                    if (0 === $this->class_count_stack[$class]) {
                        $this->class_complexity[$class] += $sub_complexity;
                    }
                }

                foreach (\class_implements($var) as $iface) {
                    if (0 === $this->class_count_stack[$iface]) {
                        $this->class_complexity[$iface] += $sub_complexity;
                    }
                }
            }
        }

        if (0 === $v->getContext()->getDepth()) {
            $contents = [];

            \arsort($this->class_complexity);

            foreach ($this->class_complexity as $name => $complexity) {
                $contents[] = new FixedWidthValue(new BaseContext($name), $complexity);
            }

            if ($contents) {
                $v->addRepresentation(new ContainerRepresentation('Class complexity', $contents), 0);
            }
        }

        $rep = new ProfileRepresentation($sub_complexity);
        /** @psalm-suppress UnsupportedPropertyReferenceUsage */
        if (\is_object($var)) {
            $rep->instance_counts = &$this->instance_counts[$spl_id];
            $rep->instance_complexity = &$this->instance_complexity[$spl_id];
        }

        $v->addRepresentation($rep, 0);

        return $v;
    }
}
