<?php

namespace Tests\Feature;

use App\Enums\GeneralLedgerStatus;
use App\Models\Account;
use App\Models\Company;
use App\Models\GeneralLedger;
use App\Models\GeneralLedgerLine;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class GeneralLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_entry_is_balanced_when_debits_equal_credits(): void
    {
        $entry = GeneralLedger::factory()->create();
        GeneralLedgerLine::factory()->for($entry)->create(['debit' => '100.50']);
        GeneralLedgerLine::factory()->for($entry)->credit('100.50')->create();

        $this->assertTrue($entry->isBalanced());
    }

    public function test_entry_is_unbalanced_when_totals_differ(): void
    {
        $entry = GeneralLedger::factory()->create();
        GeneralLedgerLine::factory()->for($entry)->create(['debit' => '100.00']);
        GeneralLedgerLine::factory()->for($entry)->credit('99.00')->create();

        $this->assertFalse($entry->isBalanced());
    }

    public function test_each_group_must_balance_on_its_own(): void
    {
        $entry = GeneralLedger::factory()->create();
        GeneralLedgerLine::factory()->for($entry)->create(['group_id' => 1, 'debit' => '10.00']);
        GeneralLedgerLine::factory()->for($entry)->credit('5.00')->create(['group_id' => 1]);
        GeneralLedgerLine::factory()->for($entry)->create(['group_id' => 2, 'debit' => '5.00']);
        GeneralLedgerLine::factory()->for($entry)->credit('10.00')->create(['group_id' => 2]);

        $this->assertFalse($entry->isBalanced());
    }

    public function test_pair_rows_round_trip_through_grouped_lines(): void
    {
        $entry = GeneralLedger::factory()->create();
        $debit = Account::factory()->create(['company_id' => $entry->company_id]);
        $credit = Account::factory()->create(['company_id' => $entry->company_id]);

        $entry->replacePairRows([
            ['debit_account_id' => $debit->id, 'credit_account_id' => $credit->id, 'description' => 'A', 'amount' => '12.50', 'dimensions' => []],
            ['debit_account_id' => $credit->id, 'credit_account_id' => $debit->id, 'description' => 'B', 'amount' => '3.00', 'dimensions' => []],
        ]);

        $entry->refresh();
        $this->assertCount(4, $entry->lines);
        $this->assertSame([1, 1, 2, 2], $entry->lines->pluck('group_id')->all());
        $this->assertTrue($entry->isBalanced());
        $this->assertSame([
            ['debit_account_id' => $debit->id, 'credit_account_id' => $credit->id, 'description' => 'A', 'amount' => '12.50', 'dimensions' => []],
            ['debit_account_id' => $credit->id, 'credit_account_id' => $debit->id, 'description' => 'B', 'amount' => '3.00', 'dimensions' => []],
        ], $entry->pairRows());
    }

    public function test_number_is_unique_per_company(): void
    {
        $company = Company::factory()->create();
        GeneralLedger::factory()->for($company)->create(['number' => 'JE-1']);

        $this->expectException(QueryException::class);

        GeneralLedger::factory()->for($company)->create(['number' => 'JE-1']);
    }

    public function test_line_cannot_have_both_debit_and_credit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        GeneralLedgerLine::factory()->create(['debit' => '10.00', 'credit' => '10.00']);
    }

    public function test_deleting_entry_deletes_its_lines(): void
    {
        $entry = GeneralLedger::factory()->create();
        GeneralLedgerLine::factory()->for($entry)->create();

        $entry->delete();

        $this->assertDatabaseCount('general_ledger_lines', 0);
    }

    public function test_new_entries_are_drafts(): void
    {
        $entry = GeneralLedger::factory()->create();

        $this->assertSame(GeneralLedgerStatus::Draft, $entry->refresh()->status);
        $this->assertFalse($entry->isPosted());
    }

    public function test_balanced_entry_can_be_posted(): void
    {
        $user = User::factory()->create();
        $entry = GeneralLedger::factory()->create();
        GeneralLedgerLine::factory()->for($entry)->create(['debit' => '40.00']);
        GeneralLedgerLine::factory()->for($entry)->credit('40.00')->create();

        $entry->post($user);

        $entry->refresh();
        $this->assertTrue($entry->isPosted());
        $this->assertNotNull($entry->posted_at);
        $this->assertSame($user->id, $entry->posted_by);
    }

    public function test_unbalanced_entry_cannot_be_posted(): void
    {
        $entry = GeneralLedger::factory()->create();
        GeneralLedgerLine::factory()->for($entry)->create(['debit' => '40.00']);
        GeneralLedgerLine::factory()->for($entry)->credit('30.00')->create();

        try {
            $entry->post();
            $this->fail('Posting an unbalanced entry should fail.');
        } catch (LogicException) {
            $this->assertFalse($entry->refresh()->isPosted());
        }
    }

    public function test_entry_without_lines_cannot_be_posted(): void
    {
        $entry = GeneralLedger::factory()->create();

        $this->expectException(LogicException::class);

        $entry->post();
    }

    public function test_entry_cannot_be_posted_twice(): void
    {
        $entry = GeneralLedger::factory()->posted()->create();

        $this->expectException(LogicException::class);

        $entry->post();
    }

    public function test_posted_entry_cannot_be_updated(): void
    {
        $entry = GeneralLedger::factory()->posted()->create(['description' => 'Original']);

        try {
            $entry->update(['description' => 'Changed']);
            $this->fail('Updating a posted entry should fail.');
        } catch (LogicException) {
            $this->assertSame('Original', $entry->refresh()->description);
        }
    }

    public function test_posted_entry_cannot_be_deleted(): void
    {
        $entry = GeneralLedger::factory()->posted()->create();

        try {
            $entry->delete();
            $this->fail('Deleting a posted entry should fail.');
        } catch (LogicException) {
            $this->assertModelExists($entry);
        }
    }

    public function test_lines_of_a_posted_entry_cannot_be_changed(): void
    {
        $entry = GeneralLedger::factory()->posted()->create();
        $line = $entry->lines()->firstOrFail();

        try {
            $line->update(['debit' => '99.00']);
            $this->fail('Updating a line of a posted entry should fail.');
        } catch (LogicException) {
        }

        try {
            $line->delete();
            $this->fail('Deleting a line of a posted entry should fail.');
        } catch (LogicException) {
        }

        try {
            GeneralLedgerLine::factory()->for($entry)->create();
            $this->fail('Adding a line to a posted entry should fail.');
        } catch (LogicException) {
        }

        try {
            $entry->replacePairRows([]);
            $this->fail('Replacing the rows of a posted entry should fail.');
        } catch (LogicException) {
        }

        $this->assertCount(2, $entry->lines()->get());
    }

    public function test_new_entry_cannot_start_posted(): void
    {
        $this->expectException(LogicException::class);

        GeneralLedger::factory()->create(['status' => GeneralLedgerStatus::Posted]);
    }
}
