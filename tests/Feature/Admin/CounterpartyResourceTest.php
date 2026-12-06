<?php

/**
 * Grama - open source accounting software.
 * Copyright (C) 2026 SIA Molssoft Latvija
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */

namespace Tests\Feature\Admin;

use App\Filament\Resources\Counterparties\Pages\CreateCounterparty;
use App\Filament\Resources\Counterparties\Pages\EditCounterparty;
use App\Filament\Resources\Counterparties\Pages\ListCounterparties;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CounterpartyResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_shows_only_the_current_companys_counterparties(): void
    {
        $other = Counterparty::factory()->create();
        $company = $this->signIn();
        $own = Counterparty::factory()->create(['company_id' => $company->id]);

        Livewire::test(ListCounterparties::class)
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_list_can_be_filtered_by_role(): void
    {
        $company = $this->signIn();
        $customer = Counterparty::factory()->create(['company_id' => $company->id]);
        $supplier = Counterparty::factory()->supplier()->create(['company_id' => $company->id]);

        Livewire::test(ListCounterparties::class)
            ->filterTable('suppliers')
            ->assertCanSeeTableRecords([$supplier])
            ->assertCanNotSeeTableRecords([$customer]);
    }

    public function test_counterparty_is_created_for_the_current_company(): void
    {
        $company = $this->signIn();

        Livewire::test(CreateCounterparty::class)
            ->fillForm([
                'name' => 'SIA Piemērs',
                'registration_number' => '40003012345',
                'is_customer' => true,
                'is_supplier' => true,
                'city' => 'Rīga',
                'country' => 'LV',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('counterparties', [
            'company_id' => $company->id,
            'name' => 'SIA Piemērs',
            'is_customer' => true,
            'is_supplier' => true,
        ]);
    }

    public function test_name_is_required(): void
    {
        $this->signIn();

        Livewire::test(CreateCounterparty::class)
            ->fillForm(['name' => ''])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required']);
    }

    public function test_counterparty_can_be_updated_and_deleted(): void
    {
        $company = $this->signIn();
        $counterparty = Counterparty::factory()->create(['company_id' => $company->id]);

        Livewire::test(EditCounterparty::class, ['record' => $counterparty->getKey()])
            ->fillForm(['name' => 'Renamed'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Renamed', $counterparty->fresh()->name);

        $counterparty->delete();
        $this->assertModelMissing($counterparty);
    }

    public function test_user_without_permission_cannot_create_counterparties(): void
    {
        $this->signIn([]);

        $this->get('/'.Filament::getTenant()->slug.'/counterparties/create')->assertForbidden();
    }

    private function signIn(?array $permissions = null): Company
    {
        $user = User::factory()->create();
        $company = Company::factory()->create();
        $role = $permissions === null
            ? $company->administratorRole()
            : Role::factory()->create(['company_id' => $company->id, 'permissions' => $permissions]);
        $user->companies()->attach($company, ['role_id' => $role->id]);

        $this->actingAs($user);
        Filament::setCurrentPanel('admin');
        Filament::setTenant($company);

        $this->get("/{$company->slug}/counterparties")->assertOk();

        return $company;
    }
}
