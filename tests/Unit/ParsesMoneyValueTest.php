<?php

namespace Tests\Unit;

use App\Support\ParsesMoneyValue;
use PHPUnit\Framework\TestCase;

class ParsesMoneyValueTest extends TestCase
{
    public function test_parses_api_formatted_delivery_with_currency(): void
    {
        $this->assertSame('0.00', ParsesMoneyValue::tryParse('0.00 ر.س.'));
        $this->assertSame('0.00', ParsesMoneyValue::tryParse('0.00 ر.س'));
        $this->assertSame('15.50', ParsesMoneyValue::tryParse('15.50 ر.س.'));
        $this->assertSame('1234.56', ParsesMoneyValue::tryParse('1,234.56 SAR'));
    }

    public function test_parses_plain_numbers(): void
    {
        $this->assertSame('10', ParsesMoneyValue::tryParse(10));
        $this->assertSame('10.5', ParsesMoneyValue::tryParse(10.5));
        $this->assertSame('10', ParsesMoneyValue::tryParse('10'));
    }

    public function test_rejects_non_money_strings(): void
    {
        $this->assertNull(ParsesMoneyValue::tryParse('delivery'));
        $this->assertNull(ParsesMoneyValue::tryParse(''));
        $this->assertNull(ParsesMoneyValue::tryParse(null));
    }
}
