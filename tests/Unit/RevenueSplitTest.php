<?php

namespace Tests\Unit;

use App\Payments\PhoneNumber;
use App\Payments\RevenueSplit;
use App\Reports\Csv;
use App\Reports\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RevenueSplitTest extends TestCase
{
    #[DataProvider('amounts')]
    public function test_it_splits_80_20_in_whole_cents(int $amount, int $organizer, int $platform): void
    {
        $split = RevenueSplit::of($amount);

        $this->assertSame([$organizer, $platform], [$split->organizer, $split->platform]);
    }

    /** @return array<string, array{int, int, int}> */
    public static function amounts(): array
    {
        return [
            'nothing' => [0, 0, 0],
            'one cent goes to the organizer' => [1, 1, 0],
            'two cents' => [2, 2, 0],
            'three cents' => [3, 2, 1],
            'KES 1,000' => [100000, 80000, 20000],
            'odd cents' => [101, 81, 20],
            'KES 13.57' => [1357, 1086, 271],
            'too large to multiply by 80' => [PHP_INT_MAX, 7378697629483820646, 1844674407370955161],
        ];
    }

    public function test_the_shares_always_add_up_to_the_payment(): void
    {
        foreach (range(0, 2500) as $amount) {
            $split = RevenueSplit::of($amount);

            $this->assertSame($amount, $split->organizer + $split->platform);
            $this->assertSame(intdiv($amount * 80 + 50, 100), $split->organizer);
        }
    }

    public function test_a_negative_payment_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RevenueSplit::of(-1);
    }

    public function test_money_is_written_without_rounding(): void
    {
        $this->assertSame('0.05', Money::decimal(5));
        $this->assertSame('-1.05', Money::decimal(-105));
        $this->assertSame('90071992547409.93', Money::decimal(9007199254740993));
        $this->assertSame('1,234,567.80', Money::format(123456780));
        $this->assertSame('-0.50', Money::format(-50));
    }

    public function test_cells_that_look_like_formulas_become_text(): void
    {
        foreach (['=1+1', '+254', '-2', '@SUM(A1)', "\t=1", "\r=1", ' =1', "\n=1", "\u{00A0}=1", '＝1+1'] as $cell) {
            $this->assertSame("'".$cell, Csv::safe($cell));
        }

        foreach (['Jazz = life', 'KES 10', '', '12.50', 7] as $cell) {
            $this->assertSame((string) $cell, Csv::safe($cell));
        }
    }

    public function test_phone_numbers_are_normalized_and_masked(): void
    {
        foreach (['0712345678', '0712 345 678', '254712345678', '+254 712-345-678'] as $phone) {
            $this->assertSame('+254712345678', PhoneNumber::normalize($phone));
        }

        $this->assertDoesNotMatchRegularExpression(PhoneNumber::PATTERN, PhoneNumber::normalize('+14155550100'));
        $this->assertSame('•••• 678', PhoneNumber::mask('+254712345678'));
    }
}
