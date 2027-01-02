<?php

namespace Tests\Unit;

use App\Support\GhanaPhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GhanaPhoneNumberTest extends TestCase
{
    #[DataProvider('waysToWriteOneNumber')]
    public function test_every_usual_form_gives_the_same_number(string $typed): void
    {
        $this->assertSame('+233241234567', GhanaPhoneNumber::toInternational($typed));
    }

    public static function waysToWriteOneNumber(): array
    {
        return [
            'local' => ['0241234567'],
            'local with spaces' => ['024 123 4567'],
            'local with dashes' => ['024-123-4567'],
            'local with dots' => ['024.123.4567'],
            'local with brackets' => ['(024) 123 4567'],
            'country code' => ['233241234567'],
            'international' => ['+233241234567'],
            'international with spaces' => ['+233 24 123 4567'],
            'international with the local zero' => ['+233 (0)24 123 4567'],
            'international dialled with zeros' => ['00233241234567'],
            'copied with invisible marks' => ["\u{202A}+233\u{00A0}24\u{00A0}123\u{2011}4567\u{202C}"],
            'invisible mark inside the number' => ["+233\u{200E}241234567"],
        ];
    }

    public function test_a_landline_is_accepted(): void
    {
        $this->assertSame('+233302123456', GhanaPhoneNumber::toInternational('030 212 3456'));
    }

    #[DataProvider('refusedNumbers')]
    public function test_other_input_is_refused(string $typed): void
    {
        $this->assertNull(GhanaPhoneNumber::toInternational($typed));
    }

    public static function refusedNumbers(): array
    {
        return [
            'empty' => [''],
            'only a plus' => ['+'],
            'much too short' => ['0241'],
            'one digit short' => ['024123456'],
            'one digit long' => ['02412345678'],
            'unused prefix' => ['0991234567'],
            'letters' => ['not a number'],
            'letters as keypad digits' => ['024 CALL NOW'],
            'text around a number' => ['call 0241234567'],
            'extension' => ['0241234567 ext 5'],
            'extension sign' => ['0241234567#5'],
            'two numbers' => ['0241234567 / 0201234567'],
            'two numbers with a space' => ['0241234567 0201234567'],
            'two numbers with a plus' => ['0241234567+233201234567'],
            'plus inside the number' => ['0241234567+5'],
            'Nigeria' => ['+2348031234567'],
            'United Kingdom' => ['+447400123456'],
            'broken text' => ["\xB1\x31"],
            'very long' => [str_repeat('0241234567', 1000)],
        ];
    }
}
