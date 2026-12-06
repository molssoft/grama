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

use App\Enums\GeneralLedgerStatus;
use App\Filament\Resources\GeneralLedgers\Pages\CreateGeneralLedger;
use App\Filament\Resources\GeneralLedgers\Pages\EditGeneralLedger;
use App\Filament\Resources\GeneralLedgers\Pages\ListGeneralLedgers;
use App\Filament\Resources\GeneralLedgers\Pages\ViewGeneralLedger;
use App\Models\Account;
use App\Models\Company;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\GeneralLedger;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GeneralLedgerResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_shows_only_the_current_companys_entries(): void
    {
        $other = GeneralLedger::factory()->create();
        $company = $this->signIn();
        $own = GeneralLedger::factory()->create(['company_id' => $company->id]);

        Livewire::test(ListGeneralLedgers::class)
            ->assertCanSeeTableRecords([$own])
            ->assertTableColumnExists('status')
            ->assertTableColumnStateSet('status', GeneralLedgerStatus::Draft, $own)
            ->assertTableActionVisible('post', $own)
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_entry_is_created_with_a_debit_and_credit_line_per_row(): void
    {
        $company = $this->signIn();
        $cash = Account::factory()->create(['company_id' => $company->id]);
        $revenue = Account::factory()->create(['company_id' => $company->id]);

        Livewire::test(CreateGeneralLedger::class)
            ->fillForm([
                'number' => 'JE-1',
                'date' => '2026-11-26',
                'rows' => [
                    ['debit_account_id' => $cash->id, 'credit_account_id' => $revenue->id, 'amount' => 50],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $entry = GeneralLedger::where('number', 'JE-1')->firstOrFail();
        $this->assertSame($company->id, $entry->company_id);
        $this->assertSame(auth()->id(), $entry->created_by);
        $this->assertCount(2, $entry->lines);
        $this->assertSame([1], $entry->lines->pluck('group_id')->unique()->all());
        $this->assertTrue($entry->isBalanced());
    }

    public function test_foreign_currency_entry_is_converted_to_the_base_currency_and_keeps_the_original_amount(): void
    {
        $company = $this->signIn();
        $eur = Currency::factory()->create(['code' => 'EUR']);
        $usd = Currency::factory()->create(['code' => 'USD']);
        $company->update(['base_currency_id' => $eur->id]);
        Filament::setTenant($company->refresh());
        CurrencyRate::factory()->create(['currency_id' => $usd->id, 'company_id' => null, 'date' => '2026-11-26', 'rate' => '1.25']);
        $cash = Account::factory()->create(['company_id' => $company->id]);
        $revenue = Account::factory()->create(['company_id' => $company->id]);

        Livewire::test(CreateGeneralLedger::class)
            ->fillForm(['number' => 'JE-1', 'date' => '2026-11-26', 'currency_id' => $usd->id])
            ->assertFormSet(['exchange_rate' => '0.80000000'])
            ->assertSee('Amount (EUR)')
            ->fillForm(['rows' => [
                ['debit_account_id' => $cash->id, 'credit_account_id' => $revenue->id, 'amount' => 100],
            ]])
            ->call('create')
            ->assertHasNoFormErrors();

        $entry = GeneralLedger::where('number', 'JE-1')->firstOrFail();
        $debit = $entry->lines->first();
        $this->assertSame('80.00', $debit->debit);
        $this->assertSame('100.00', $debit->currency_amount);
        $this->assertSame($usd->id, $debit->currency_id);
        $this->assertTrue($entry->isBalanced());
        $this->assertEquals(100, $entry->pairRows()[0]['amount']);
    }

    public function test_exchange_rate_is_required_for_a_foreign_currency_entry_but_not_for_the_base_currency(): void
    {
        $company = $this->signIn();
        $eur = Currency::factory()->create(['code' => 'EUR']);
        $usd = Currency::factory()->create(['code' => 'USD']);
        $company->update(['base_currency_id' => $eur->id]);
        Filament::setTenant($company->refresh());
        $cash = Account::factory()->create(['company_id' => $company->id]);
        $revenue = Account::factory()->create(['company_id' => $company->id]);
        $rows = [['debit_account_id' => $cash->id, 'credit_account_id' => $revenue->id, 'amount' => 10]];

        Livewire::test(CreateGeneralLedger::class)
            ->fillForm(['number' => 'JE-1', 'date' => '2026-11-26', 'currency_id' => $usd->id, 'exchange_rate' => null, 'rows' => $rows])
            ->call('create')
            ->assertHasFormErrors(['exchange_rate' => 'required']);

        Livewire::test(CreateGeneralLedger::class)
            ->fillForm(['number' => 'JE-2', 'date' => '2026-11-26', 'currency_id' => $eur->id, 'rows' => $rows])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_account_is_picked_in_a_popup_and_the_row_shows_only_its_code(): void
    {
        $company = $this->signIn();
        $cash = Account::factory()->create(['company_id' => $company->id, 'code' => '99910', 'name' => 'Zebra fund']);

        $component = Livewire::test(CreateGeneralLedger::class);
        $key = array_key_first($component->get('data.rows'));

        $component
            ->callAction(
                TestAction::make('pickDebitAccountId')->schemaComponent("rows.{$key}.debit_account_id_code"),
                ['account_id' => $cash->id],
            )
            ->assertHasNoFormErrors()
            ->assertSet("data.rows.{$key}.debit_account_id", $cash->id)
            ->assertSet("data.rows.{$key}.debit_account_id_code", '99910');
    }

    public function test_picked_account_shows_its_code_when_an_entry_is_opened(): void
    {
        $company = $this->signIn();
        $cash = Account::factory()->create(['company_id' => $company->id, 'code' => '99910']);
        $revenue = Account::factory()->create(['company_id' => $company->id, 'code' => '99920']);
        $entry = GeneralLedger::factory()->create(['company_id' => $company->id]);
        $entry->replacePairRows([['debit_account_id' => $cash->id, 'credit_account_id' => $revenue->id, 'amount' => '10.00']]);

        $component = Livewire::test(EditGeneralLedger::class, ['record' => $entry->getKey()]);
        $row = array_values($component->get('data.rows'))[0];

        $this->assertSame('99910', $row['debit_account_id_code']);
        $this->assertSame('99920', $row['credit_account_id_code']);
    }

    public function test_debit_and_credit_account_must_differ(): void
    {
        $company = $this->signIn();
        $cash = Account::factory()->create(['company_id' => $company->id]);

        Livewire::test(CreateGeneralLedger::class)
            ->fillForm([
                'number' => 'JE-1',
                'date' => '2026-11-26',
                'rows' => [
                    ['debit_account_id' => $cash->id, 'credit_account_id' => $cash->id, 'amount' => 50],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors(['rows.0.credit_account_id']);

        $this->assertDatabaseCount('general_ledgers', 0);
    }

    public function test_editing_replaces_the_rows(): void
    {
        $company = $this->signIn();
        $cash = Account::factory()->create(['company_id' => $company->id]);
        $revenue = Account::factory()->create(['company_id' => $company->id]);
        $entry = GeneralLedger::factory()->create(['company_id' => $company->id]);
        $entry->replacePairRows([['debit_account_id' => $cash->id, 'credit_account_id' => $revenue->id, 'amount' => '10.00']]);

        Livewire::test(EditGeneralLedger::class, ['record' => $entry->getKey()])
            ->assertFormSet(function (array $state) use ($cash, $revenue): void {
                $this->assertEquals([$cash->id, $revenue->id], [array_values($state['rows'])[0]['debit_account_id'], array_values($state['rows'])[0]['credit_account_id']]);
            })
            ->fillForm(['rows' => [
                ['debit_account_id' => $revenue->id, 'credit_account_id' => $cash->id, 'amount' => 25],
            ]])
            ->call('save')
            ->assertHasNoFormErrors();

        $entry->refresh();
        $this->assertCount(2, $entry->lines);
        $this->assertSame('25.00', $entry->lines->first()->debit);
        $this->assertSame($revenue->id, $entry->lines->first()->account_id);
    }

    public function test_balanced_draft_is_posted_from_the_edit_page(): void
    {
        $company = $this->signIn();
        $cash = Account::factory()->create(['company_id' => $company->id]);
        $revenue = Account::factory()->create(['company_id' => $company->id]);
        $entry = GeneralLedger::factory()->create(['company_id' => $company->id]);
        $entry->replacePairRows([['debit_account_id' => $cash->id, 'credit_account_id' => $revenue->id, 'amount' => '10.00']]);

        Livewire::test(EditGeneralLedger::class, ['record' => $entry->getKey()])
            ->callAction('post')
            ->assertRedirect();

        $entry->refresh();
        $this->assertTrue($entry->isPosted());
        $this->assertSame(auth()->id(), $entry->posted_by);
    }

    public function test_posted_entry_can_be_viewed_but_not_edited_or_deleted(): void
    {
        $company = $this->signIn();
        $entry = GeneralLedger::factory()->posted()->create(['company_id' => $company->id]);

        $this->get("/{$company->slug}/general-ledgers/{$entry->getKey()}/edit")->assertForbidden();

        Livewire::test(ViewGeneralLedger::class, ['record' => $entry->getKey()])->assertOk();

        Livewire::test(ListGeneralLedgers::class)
            ->assertTableActionHidden('delete', $entry)
            ->assertTableActionHidden('edit', $entry)
            ->assertTableActionHidden('post', $entry)
            ->assertTableActionVisible('view', $entry);
    }

    public function test_edit_page_tells_the_user_the_entry_is_a_draft(): void
    {
        $company = $this->signIn();
        $entry = GeneralLedger::factory()->create(['company_id' => $company->id]);

        Livewire::test(EditGeneralLedger::class, ['record' => $entry->getKey()])
            ->assertSee(__('app.general_ledger.draft_notice'))
            ->assertDontSee(__('app.general_ledger.posted_notice'));
    }

    public function test_view_page_tells_the_user_the_entry_is_posted(): void
    {
        $company = $this->signIn();
        $entry = GeneralLedger::factory()->posted()->create(['company_id' => $company->id]);

        Livewire::test(ViewGeneralLedger::class, ['record' => $entry->getKey()])
            ->assertSee(__('app.general_ledger.posted_notice'))
            ->assertDontSee(__('app.general_ledger.draft_notice'));
    }

    public function test_draft_is_posted_from_the_list(): void
    {
        $company = $this->signIn();
        $entry = GeneralLedger::factory()->create(['company_id' => $company->id]);
        $cash = Account::factory()->create(['company_id' => $company->id]);
        $revenue = Account::factory()->create(['company_id' => $company->id]);
        $entry->replacePairRows([['debit_account_id' => $cash->id, 'credit_account_id' => $revenue->id, 'amount' => '5.00']]);

        Livewire::test(ListGeneralLedgers::class)
            ->callAction(TestAction::make('post')->table($entry));

        $this->assertTrue($entry->refresh()->isPosted());
    }

    public function test_entry_without_lines_is_not_posted_from_the_list(): void
    {
        $company = $this->signIn();
        $entry = GeneralLedger::factory()->create(['company_id' => $company->id]);

        Livewire::test(ListGeneralLedgers::class)
            ->callAction(TestAction::make('post')->table($entry))
            ->assertNotified(__('app.general_ledger.cannot_post'));

        $this->assertFalse($entry->refresh()->isPosted());
    }

    public function test_user_without_permission_cannot_post(): void
    {
        $company = $this->signIn([]);
        $entry = GeneralLedger::factory()->create(['company_id' => $company->id]);

        Livewire::test(ListGeneralLedgers::class)->assertTableActionHidden('post', $entry);
    }

    public function test_user_without_permission_cannot_create_entries(): void
    {
        $this->signIn([]);

        $this->get('/'.Filament::getTenant()->slug.'/general-ledgers/create')->assertForbidden();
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

        $this->get("/{$company->slug}/general-ledgers")->assertOk();

        return $company;
    }
}
