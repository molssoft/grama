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

namespace App\Filament\Resources\GeneralLedgers\Schemas;

use App\Models\Account;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Dimension;
use App\Models\DimensionValue;
use App\Models\GeneralLedger;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class GeneralLedgerForm
{
    public static function configure(Schema $schema): Schema
    {
        $dimensions = Dimension::query()
            ->whereBelongsTo(Filament::getTenant())
            ->with('values')
            ->orderBy('code')
            ->get();

        return $schema
            ->components([
                Callout::make(__('app.general_ledger.draft_notice'))
                    ->warning()
                    ->visible(fn (?GeneralLedger $record): bool => ! $record?->isPosted())
                    ->columnSpanFull(),
                Callout::make(__('app.general_ledger.posted_notice'))
                    ->description(fn (?GeneralLedger $record): ?string => $record?->posted_at === null ? null : __('app.general_ledger.posted_notice_description', [
                        'date' => $record->posted_at->format('Y-m-d H:i'),
                        'user' => $record->poster?->name ?? '—',
                    ]))
                    ->success()
                    ->visible(fn (?GeneralLedger $record): bool => (bool) $record?->isPosted())
                    ->columnSpanFull(),
                Grid::make(['default' => 2, 'md' => 12])
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('number')
                            ->label(__('app.general_ledger.number'))
                            ->required()
                            ->maxLength(32)
                            ->columnSpan(['default' => 1, 'md' => 2])
                            ->default(fn (): string => (string) (GeneralLedger::query()->whereBelongsTo(Filament::getTenant())->count() + 1))
                            ->unique(
                                GeneralLedger::class,
                                'number',
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('company_id', Filament::getTenant()?->getKey()),
                            ),
                        DatePicker::make('date')
                            ->label(__('app.general_ledger.date'))
                            ->required()
                            ->columnSpan(['default' => 1, 'md' => 3])
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::fillExchangeRate($get, $set))
                            ->default(now()),
                        Select::make('currency_id')
                            ->label(__('app.general_ledger.currency'))
                            ->options(fn (): array => Currency::query()
                                ->where('is_active', true)
                                ->orderBy('code')
                                ->pluck('code', 'id')
                                ->all())
                            ->searchable()
                            ->columnSpan(['default' => 1, 'md' => 2])
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::fillExchangeRate($get, $set))
                            ->default(fn (): ?int => Filament::getTenant()?->base_currency_id),
                        TextInput::make('exchange_rate')
                            ->label(__('app.general_ledger.exchange_rate'))
                            ->numeric()
                            ->minValue(0.00000001)
                            ->required()
                            ->live(onBlur: true)
                            ->visible(fn (Get $get): bool => self::isForeignCurrency($get('currency_id')))
                            ->columnSpan(['default' => 1, 'md' => 2]),
                        TextInput::make('reference')
                            ->label(__('app.general_ledger.reference'))
                            ->maxLength(255)
                            ->columnSpan(['default' => 1, 'md' => 3]),
                    ]),
                Textarea::make('description')
                    ->label(__('app.general_ledger.description'))
                    ->columnSpanFull(),
                Repeater::make('rows')
                    ->label(__('app.general_ledger.lines'))
                    ->columnSpanFull()
                    ->minItems(1)
                    ->defaultItems(1)
                    ->table(fn (Get $get): array => [
                        Repeater\TableColumn::make(__('app.general_ledger.debit_account'))->width('9rem'),
                        Repeater\TableColumn::make(__('app.general_ledger.credit_account'))->width('9rem'),
                        Repeater\TableColumn::make(__('app.general_ledger.line_description')),
                        Repeater\TableColumn::make(__('app.general_ledger.amount'))->width('8rem'),
                        ...(self::isForeignCurrency($get('currency_id'))
                            ? [Repeater\TableColumn::make(__('app.general_ledger.base_amount', ['currency' => Filament::getTenant()?->baseCurrency?->code]))->width('8rem')]
                            : []),
                        ...$dimensions->map(fn (Dimension $dimension): Repeater\TableColumn => Repeater\TableColumn::make($dimension->name))->all(),
                    ])
                    ->schema([
                        self::accountPicker('debit_account_id', __('app.general_ledger.debit_account')),
                        self::accountPicker('credit_account_id', __('app.general_ledger.credit_account'), differentFrom: 'debit_account_id'),
                        TextInput::make('description')
                            ->label(__('app.general_ledger.line_description'))
                            ->maxLength(255),
                        TextInput::make('amount')
                            ->label(__('app.general_ledger.amount'))
                            ->numeric()
                            ->minValue(0.01)
                            ->live(onBlur: true)
                            ->required(),
                        Text::make(function (Get $get): string {
                            $amount = $get('amount');
                            $rate = $get('../../exchange_rate');

                            return is_numeric($amount) && is_numeric($rate)
                                ? number_format((float) GeneralLedger::convertToBase($amount, $rate), 2, '.', ' ')
                                : '—';
                        })
                            ->visible(fn (Get $get): bool => self::isForeignCurrency($get('../../currency_id'))),
                        ...$dimensions->map(fn (Dimension $dimension): Select => Select::make('dimensions.'.$dimension->getKey())
                            ->label($dimension->name)
                            ->options($dimension->values->mapWithKeys(fn (DimensionValue $value): array => [$value->getKey() => $value->display_name])->all())
                            ->searchable())->all(),
                    ]),
            ]);
    }

    /**
     * Read-only text box with the chosen account's code and a button that opens a popup to pick the account.
     *
     * The popup holds a searchable list showing the code with the name; the row only keeps the id (in a hidden
     * field named `$name`) and shows the code, which keeps the lines table narrow.
     */
    private static function accountPicker(string $name, string $label, ?string $differentFrom = null): Group
    {
        $postableAccounts = fn (): Builder => Account::query()
            ->whereBelongsTo(Filament::getTenant())
            ->where('is_postable', true)
            ->where('is_active', true)
            ->orderBy('code');

        $accountOptions = fn (?string $search = null): array => $postableAccounts()
            ->when(filled($search), fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query
                ->whereLike('code', $search.'%')
                ->orWhereLike('name', '%'.$search.'%')))
            ->limit(100)
            ->get()
            ->mapWithKeys(fn (Account $account): array => [$account->getKey() => $account->code.' – '.$account->name])
            ->all();

        $hidden = Hidden::make($name)->required();

        if ($differentFrom !== null) {
            $hidden->different($differentFrom);
        }

        return Group::make([
            $hidden,
            TextInput::make($name.'_code')
                ->label($label)
                ->readOnly()
                ->placeholder('—')
                ->required(fn (Get $get): bool => blank($get($name)))
                ->afterStateHydrated(fn (TextInput $component, Get $get) => $component->state(
                    filled($get($name)) ? $postableAccounts()->whereKey($get($name))->value('code') : null,
                ))
                ->suffixAction(
                    Action::make('pick'.str($name)->studly())
                        ->icon(Heroicon::OutlinedMagnifyingGlass)
                        ->tooltip(__('app.general_ledger.pick_account'))
                        ->modalHeading($label)
                        ->modalWidth(Width::Large)
                        ->modalSubmitActionLabel(__('app.general_ledger.pick'))
                        ->fillForm(fn (Get $get): array => ['account_id' => $get($name)])
                        ->schema([
                            TextInput::make('search')
                                ->hiddenLabel()
                                ->placeholder(__('app.general_ledger.search_accounts'))
                                ->prefixIcon(Heroicon::OutlinedMagnifyingGlass)
                                ->autofocus()
                                ->live(debounce: 300)
                                ->dehydrated(false),
                            Radio::make('account_id')
                                ->hiddenLabel()
                                ->options(fn (Get $get): array => $accountOptions($get('search')))
                                ->columns(1)
                                ->gridDirection('row')
                                ->extraAttributes(['style' => 'max-height:20rem;overflow-x:hidden;overflow-y:auto;padding-inline-end:.5rem'])
                                ->required(),
                        ])
                        ->action(function (array $data, Set $set) use ($name, $postableAccounts): void {
                            $set($name, $data['account_id']);
                            $set($name.'_code', $postableAccounts()->whereKey($data['account_id'])->value('code'));
                        }),
                ),
        ]);
    }

    private static function isForeignCurrency(mixed $currencyId): bool
    {
        return filled($currencyId) && (int) $currencyId !== (int) Filament::getTenant()?->base_currency_id;
    }

    /**
     * Suggests the rate of the entry's currency to the base currency on the entry's date; it stays editable.
     */
    private static function fillExchangeRate(Get $get, Set $set): void
    {
        $tenant = Filament::getTenant();
        $currency = filled($get('currency_id')) ? Currency::find($get('currency_id')) : null;

        if (! self::isForeignCurrency($get('currency_id')) || $currency === null || blank($get('date'))) {
            $set('exchange_rate', null);

            return;
        }

        $set('exchange_rate', CurrencyRate::rateBetween($currency, $tenant->baseCurrency, Carbon::parse($get('date')), $tenant));
    }
}
