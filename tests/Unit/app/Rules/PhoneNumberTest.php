<?php

namespace Tests\Unit\app\Rules;

use PHPUnit\Framework\Attributes\DataProvider;
use App\Rules\PhoneNumber;
use Tests\TestCase;

final class PhoneNumberTest extends TestCase
{
    public static function validPhoneNumberProvider(): array
    {
        return [
            // Regular Dutch notations
            ['+31611223344'],
            ['+31612345678'],
            ['+31(0)612345678'],
            ['(+31)(0)612345678'],
            ['(+31)0612345678'],
            ['(+31)612345678'],
            ['0612345678'],
            ['06-12345678'],
            ['06 12345678'],
            ['06 - 12 34 56 78'],
            ['+316-12345678'],
            ['0031612345678'],
            ['00310612345678'],
            ['0031(0)612345678'],
            ['(0031)0612345678'],
            ['(0031)(0)612345678'],
            // Area codes between brackets, including ones containing a 0
            ['(034) 123-1234'],
            ['(058) 1234567'],
            ['(010) 1234567'],
            ['(020) 1234567'],
            ['(06) 12345678'],
            ['058 1234567'],
            ['058 123 45 67'],
            // Dots, slashes, en dash, non-breaking space, tab
            ['06.12345678'],
            ['06/12345678'],
            ["06\u{2013}12345678"],
            ["06\u{2014}12345678"],
            ["06\u{00A0}12345678"],
            ["06\u{202F}12345678"],
            ["06\t12345678"],
            [' 0612345678 '],
            // Belgian numbers, mobile and landline
            ['0474123456'],
            ['+32474123456'],
            ['0032474123456 '],
            ['+32(0)474123456 '],
            ['+32 2 123 45 67'],
            ['031234567'],
            ['+3231234567'],
            // Other countries
            ['+49 30 12345678'],
            ['+1 (212) 555-1234'],
            ['+44 20 7946 0958'],
            ['+352 123456'],
            // Lengths: 8 to 15 digits
            ['12345678'],
            ['+123456789012345'],
            ['00123456789012345'],
            // Integers are accepted too
            [612345678],
        ];
    }

    public static function invalidPhoneNumberProvider(): array
    {
        return [
            [''],
            ['abc'],
            ['fdkslfasjl'],
            ['tel: 0612345678'],
            ['0612345678 / 0201234567'],
            ['0612345678, 0201234567'],
            ['06 1234 567 ext 12'],
            ['1234567'],
            ['+1234567'],
            ['1234567890123456'],
            ['+1234567890123456'],
            ['++31612345678'],
            ['0612345678+'],
            ["\xB1\x31"],
            [null],
            [true],
            [['0612345678']],
        ];
    }

    #[DataProvider('validPhoneNumberProvider')]
    public function test_valid_phone_numbers_pass(mixed $phoneNumber): void
    {
        foreach (['nl', 'be'] as $country) {
            $this->assertTrue(
                (new PhoneNumber($country))->passes('phone_number', $phoneNumber),
                "Expected phone number to pass for country {$country}"
            );
        }
    }

    #[DataProvider('invalidPhoneNumberProvider')]
    public function test_invalid_phone_numbers_fail(mixed $phoneNumber): void
    {
        foreach (['nl', 'be'] as $country) {
            $this->assertFalse(
                (new PhoneNumber($country))->passes('phone_number', $phoneNumber),
                "Expected phone number to fail for country {$country}"
            );
        }
    }
}
