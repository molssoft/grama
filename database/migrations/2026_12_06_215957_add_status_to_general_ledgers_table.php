<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * An entry starts as a draft and can be posted once it balances. A posted entry is final: neither it
     * nor its lines can be changed or deleted. On PostgreSQL triggers enforce this (and the balance check
     * at posting time) so it holds even for writes that bypass the models.
     */
    public function up(): void
    {
        Schema::table('general_ledgers', function (Blueprint $table) {
            $table->string('status')->default('draft')->after('number');
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['company_id', 'status']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            create function general_ledgers_guard() returns trigger language plpgsql as $$
            begin
                if tg_op = 'INSERT' then
                    if new.status <> 'draft' then
                        raise exception 'A new journal entry must be a draft.';
                    end if;

                    return new;
                end if;

                if old.status = 'posted' then
                    raise exception 'A posted journal entry cannot be changed or deleted.';
                end if;

                if tg_op = 'DELETE' then
                    return old;
                end if;

                if new.status = 'posted' then
                    if not exists (select 1 from general_ledger_lines where general_ledger_id = new.id) then
                        raise exception 'A journal entry without lines cannot be posted.';
                    end if;

                    if exists (
                        select 1 from general_ledger_lines
                        where general_ledger_id = new.id
                        group by group_id
                        having sum(debit) <> sum(credit)
                    ) then
                        raise exception 'An unbalanced journal entry cannot be posted.';
                    end if;
                end if;

                return new;
            end;
            $$
        SQL);

        DB::unprepared('create trigger general_ledgers_guard before insert or update or delete on general_ledgers for each row execute function general_ledgers_guard()');

        DB::unprepared(<<<'SQL'
            create function general_ledger_lines_guard() returns trigger language plpgsql as $$
            declare
                entry_id bigint;
            begin
                entry_id := case when tg_op = 'INSERT' then new.general_ledger_id else old.general_ledger_id end;

                if exists (select 1 from general_ledgers where id = entry_id and status = 'posted') then
                    raise exception 'The lines of a posted journal entry cannot be changed.';
                end if;

                if tg_op = 'DELETE' then
                    return old;
                end if;

                return new;
            end;
            $$
        SQL);

        DB::unprepared('create trigger general_ledger_lines_guard before insert or update or delete on general_ledger_lines for each row execute function general_ledger_lines_guard()');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('drop trigger if exists general_ledger_lines_guard on general_ledger_lines');
            DB::unprepared('drop function if exists general_ledger_lines_guard()');
            DB::unprepared('drop trigger if exists general_ledgers_guard on general_ledgers');
            DB::unprepared('drop function if exists general_ledgers_guard()');
        }

        Schema::table('general_ledgers', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'status']);
            $table->dropConstrainedForeignId('posted_by');
            $table->dropColumn(['status', 'posted_at']);
        });
    }
};
