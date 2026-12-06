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
use App\Models\Dimension;
use App\Models\DimensionValue;
use App\Models\GeneralLedger;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Schema;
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
                    ->description(__('app.general_ledger.draft_notice_description'))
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
                TextInput::make('number')
                    ->label(__('app.general_ledger.number'))
                    ->required()
                    ->maxLength(32)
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
                    ->default(now()),
                TextInput::make('reference')
                    ->label(__('app.general_ledger.reference'))
                    ->maxLength(255),
                Textarea::make('description')
                    ->label(__('app.general_ledger.description'))
                    ->columnSpanFull(),
                Repeater::make('rows')
                    ->label(__('app.general_ledger.lines'))
                    ->columnSpanFull()
                    ->minItems(1)
                    ->defaultItems(1)
                    ->table([
                        Repeater\TableColumn::make(__('app.general_ledger.debit_account'))->width('9rem'),
                        Repeater\TableColumn::make(__('app.general_ledger.credit_account'))->width('9rem'),
                        Repeater\TableColumn::make(__('app.general_ledger.line_description')),
                        Repeater\TableColumn::make(__('app.general_ledger.amount'))->width('8rem'),
                        ...$dimensions->map(fn (Dimension $dimension): Repeater\TableColumn => Repeater\TableColumn::make($dimension->name))->all(),
                    ])
                    ->schema([
                        self::accountSelect('debit_account_id', __('app.general_ledger.debit_account')),
                        self::accountSelect('credit_account_id', __('app.general_ledger.credit_account'))
                            ->different('debit_account_id'),
                        TextInput::make('description')
                            ->label(__('app.general_ledger.line_description'))
                            ->maxLength(255),
                        TextInput::make('amount')
                            ->label(__('app.general_ledger.amount'))
                            ->numeric()
                            ->minValue(0.01)
                            ->required(),
                        ...$dimensions->map(fn (Dimension $dimension): Select => Select::make('dimensions.'.$dimension->getKey())
                            ->label($dimension->name)
                            ->options($dimension->values->mapWithKeys(fn (DimensionValue $value): array => [$value->getKey() => $value->display_name])->all())
                            ->searchable())->all(),
                    ]),
            ]);
    }

    /**
     * Select of the company's active accounts that can be posted to.
     *
     * Only the account code is shown; the name appears as a tooltip to save room in the lines table.
     */
    private static function accountSelect(string $name, string $label): Select
    {
        $postableAccounts = fn (): Builder => Account::query()
            ->whereBelongsTo(Filament::getTenant())
            ->where('is_postable', true)
            ->where('is_active', true)
            ->orderBy('code');

        $codeWithNameTooltip = fn (Account $account): string => '<span title="'.e($account->name).'">'.e($account->code).'</span>';

        return Select::make($name)
            ->label($label)
            ->allowHtml()
            ->options(fn (): array => $postableAccounts()
                ->get()
                ->mapWithKeys(fn (Account $account): array => [$account->getKey() => $codeWithNameTooltip($account)])
                ->all())
            ->getSearchResultsUsing(fn (string $search): array => $postableAccounts()
                ->where(fn (Builder $query): Builder => $query
                    ->whereLike('code', $search.'%')
                    ->orWhereLike('name', '%'.$search.'%'))
                ->limit(50)
                ->get()
                ->mapWithKeys(fn (Account $account): array => [$account->getKey() => $codeWithNameTooltip($account)])
                ->all())
            ->searchable()
            ->required();
    }
}
