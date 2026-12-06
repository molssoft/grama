<?php

namespace App\Models;

use App\Enums\GeneralLedgerStatus;
use Database\Factories\GeneralLedgerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

#[Fillable(['company_id', 'created_by', 'number', 'date', 'currency_id', 'exchange_rate', 'reference', 'description'])]
class GeneralLedger extends Model
{
    /** @use HasFactory<GeneralLedgerFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (GeneralLedger $entry): void {
            if ($entry->status !== GeneralLedgerStatus::Draft) {
                throw new LogicException('A new journal entry must be a draft.');
            }
        });

        static::updating(function (GeneralLedger $entry): void {
            if ($entry->getOriginal('status') === GeneralLedgerStatus::Posted) {
                throw new LogicException('A posted journal entry cannot be changed.');
            }
        });

        static::deleting(function (GeneralLedger $entry): void {
            if ($entry->isPosted()) {
                throw new LogicException('A posted journal entry cannot be deleted.');
            }
        });
    }

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'status' => GeneralLedgerStatus::class,
            'posted_at' => 'datetime',
            'exchange_rate' => 'decimal:8',
        ];
    }

    /**
     * Whether the entry is entered in a currency other than the company's base currency.
     */
    public function isInForeignCurrency(): bool
    {
        return $this->currency_id !== null
            && (int) $this->currency_id !== (int) $this->company?->base_currency_id;
    }

    /**
     * Converts an amount in the entry's currency to the base currency, rounded half up to 2 decimals.
     */
    public static function convertToBase(int|float|string $amount, int|float|string $exchangeRate): string
    {
        return bcadd(bcmul((string) $amount, (string) $exchangeRate, 8), '0.005', 2);
    }

    public function isPosted(): bool
    {
        return $this->status === GeneralLedgerStatus::Posted;
    }

    /**
     * Makes the entry final. It needs at least one line and every group of lines must balance.
     *
     * @throws LogicException when the entry is already posted, has no lines or does not balance
     */
    public function post(?User $user = null): void
    {
        DB::transaction(function () use ($user): void {
            $entry = static::query()->lockForUpdate()->findOrFail($this->getKey());

            if ($entry->isPosted()) {
                throw new LogicException('The journal entry is already posted.');
            }

            if (! $entry->lines()->reorder()->exists()) {
                throw new LogicException('A journal entry without lines cannot be posted.');
            }

            if (! $entry->isBalanced()) {
                throw new LogicException('An unbalanced journal entry cannot be posted.');
            }

            $entry->forceFill([
                'status' => GeneralLedgerStatus::Posted,
                'posted_at' => now(),
                'posted_by' => $user?->getKey(),
            ])->save();

            $this->setRawAttributes($entry->getAttributes(), true);
        });
    }

    /**
     * Whether every group of lines has equal debits and credits.
     */
    public function isBalanced(): bool
    {
        return $this->lines()
            ->reorder()
            ->select('group_id')
            ->groupBy('group_id')
            ->havingRaw('sum(debit) <> sum(credit)')
            ->doesntExist();
    }

    /**
     * The entry as the form shows it: one row per group made of a single debit line and a single credit line.
     *
     * @return list<array{debit_account_id: int, credit_account_id: int, description: ?string, amount: string, dimensions: array<int, int>}>
     */
    public function pairRows(): array
    {
        $this->loadMissing('lines.dimensionValues');

        return $this->lines->groupBy('group_id')->map(function (Collection $group): array {
            $debit = $group->first(fn (GeneralLedgerLine $line): bool => bccomp((string) $line->debit, '0', 2) > 0);
            $credit = $group->first(fn (GeneralLedgerLine $line): bool => bccomp((string) $line->credit, '0', 2) > 0);

            return [
                'debit_account_id' => $debit?->account_id,
                'credit_account_id' => $credit?->account_id,
                'description' => $debit?->description,
                'amount' => $debit?->currency_amount ?? $debit?->debit,
                'dimensions' => $debit?->dimensionValues->pluck('id', 'pivot.dimension_id')->all() ?? [],
            ];
        })->values()->all();
    }

    /**
     * Replaces all lines with one debit and one credit line per row, the two sharing a group id.
     *
     * Amounts are in the entry's currency. For a foreign currency entry the debit and credit are converted
     * to the base currency with the entry's rate, and the original amount, currency and rate are kept on the lines.
     *
     * Both lines of a row get the row's dimension values, given as dimension id => value id (empty ones are skipped).
     *
     * @param  list<array{debit_account_id: int|string, credit_account_id: int|string, description?: ?string, amount: int|float|string, dimensions?: array<int|string, int|string|null>}>  $rows
     */
    public function replacePairRows(array $rows): void
    {
        if ($this->isPosted()) {
            throw new LogicException('The lines of a posted journal entry cannot be changed.');
        }

        $foreign = $this->isInForeignCurrency();

        if ($foreign && bccomp((string) $this->exchange_rate, '0', 8) <= 0) {
            throw new InvalidArgumentException('A foreign currency entry needs an exchange rate.');
        }

        DB::transaction(function () use ($rows, $foreign): void {
            $this->lines()->delete();

            foreach (array_values($rows) as $index => $row) {
                $shared = ['group_id' => $index + 1, 'description' => $row['description'] ?? null];
                $baseAmount = $row['amount'];

                if ($foreign) {
                    $baseAmount = static::convertToBase($row['amount'], $this->exchange_rate);
                    $shared += [
                        'currency_id' => $this->currency_id,
                        'currency_amount' => $row['amount'],
                        'exchange_rate' => $this->exchange_rate,
                    ];
                }

                $lines = [
                    $this->lines()->create($shared + ['account_id' => $row['debit_account_id'], 'debit' => $baseAmount, 'credit' => 0]),
                    $this->lines()->create($shared + ['account_id' => $row['credit_account_id'], 'debit' => 0, 'credit' => $baseAmount]),
                ];

                $valueIds = array_filter($row['dimensions'] ?? []);

                if ($valueIds === []) {
                    continue;
                }

                $values = DimensionValue::query()->with('dimension')->whereKey($valueIds)->get();

                foreach ($lines as $line) {
                    foreach ($values as $value) {
                        if ((int) $value->dimension?->company_id !== (int) $this->company_id) {
                            throw new InvalidArgumentException('A dimension value must belong to the entry\'s company.');
                        }
                    }

                    $line->dimensionValues()->attach($values->mapWithKeys(fn (DimensionValue $value): array => [
                        $value->getKey() => ['dimension_id' => $value->dimension_id],
                    ])->all());
                }
            }
        });

        $this->unsetRelation('lines');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<Currency, $this>
     */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * @return HasMany<GeneralLedgerLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(GeneralLedgerLine::class)->orderBy('group_id')->orderBy('id');
    }
}
