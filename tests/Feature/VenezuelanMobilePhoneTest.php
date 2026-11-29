<?php

namespace Tests\Feature;

use App\Rules\VenezuelanMobilePhone;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class VenezuelanMobilePhoneTest extends TestCase
{
    #[TestWith(['04121234567', '584121234567'])]
    #[TestWith(['+58 (414) 123-4567', '584141234567'])]
    #[TestWith(['584241234567', '584241234567'])]
    #[TestWith(['0416 123 45 67', '584161234567'])]
    #[TestWith(['584261234567', '584261234567'])]
    #[TestWith(['04221234567', '584221234567'])]
    public function test_accepts_supported_operators_and_normalizes_national_and_international_formats(string $input, string $expected): void
    {
        $validator = Validator::make(['phone' => $input], ['phone' => [new VenezuelanMobilePhone]]);

        $this->assertTrue($validator->passes());
        $this->assertSame($expected, VenezuelanMobilePhone::normalize($input));
    }

    #[TestWith(['+5804121234567'])]
    #[TestWith(['584101234567'])]
    #[TestWith(['58412123456'])]
    #[TestWith(['5841212345678'])]
    #[TestWith(['58412abc4567'])]
    #[TestWith(['809-555-1111'])]
    #[TestWith(['58+4121234567'])]
    #[TestWith(['++584121234567'])]
    #[TestWith([584121234567])]
    public function test_rejects_invalid_operators_lengths_characters_and_non_string_values(mixed $input): void
    {
        $validator = Validator::make(['phone' => $input], ['phone' => [new VenezuelanMobilePhone]]);

        $this->assertTrue($validator->fails());
        $this->assertSame(VenezuelanMobilePhone::MESSAGE, $validator->errors()->first('phone'));
    }
}
