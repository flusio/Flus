<?php

namespace App\utils;

class ArrayHelperTest extends \PHPUnit\Framework\TestCase
{
    public function testTrimTrimsEachString(): void
    {
        $strings = ['  foo', 'bar  ', "\tbaz\n"];

        $result = ArrayHelper::trim($strings);

        $this->assertSame(['foo', 'bar', 'baz'], $result);
    }

    public function testTrimKeepsTheKeys(): void
    {
        $strings = ['foo' => ' spam ', 'bar' => ' egg '];

        $result = ArrayHelper::trim($strings);

        $this->assertSame(['foo' => 'spam', 'bar' => 'egg'], $result);
    }
}
