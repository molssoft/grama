<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\GeneralLedger;
use App\Models\GeneralLedgerLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GeneralLedger>
 */
class GeneralLedgerFactory extends Factory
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
            'created_by' => null,
            'number' => fake()->unique()->numerify('JE-######'),
            'date' => fake()->date(),
            'currency_id' => null,
            'exchange_rate' => null,
            'reference' => null,
            'description' => fake()->sentence(),
        ];
    }

    /**
     * A posted entry with one balanced debit and credit line, unless it already has lines.
     */
    public function posted(): static
    {
        return $this->afterCreating(function (GeneralLedger $entry): void {
            if (! $entry->lines()->exists()) {
                GeneralLedgerLine::factory()->for($entry)->create(['debit' => '10.00']);
                GeneralLedgerLine::factory()->for($entry)->credit('10.00')->create();
            }

            $entry->post();
        });
    }
}
