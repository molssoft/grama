<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Counterparty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Counterparty>
 */
class CounterpartyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->unique()->company(),
            'registration_number' => fake()->numerify('4##########'),
            'vat_number' => null,
            'is_customer' => true,
            'is_supplier' => false,
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'postal_code' => fake()->postcode(),
            'country' => 'LV',
            'email' => fake()->companyEmail(),
            'phone' => fake()->phoneNumber(),
            'bank_account' => null,
            'notes' => null,
            'is_active' => true,
        ];
    }

    public function supplier(): static
    {
        return $this->state(['is_customer' => false, 'is_supplier' => true]);
    }
}
