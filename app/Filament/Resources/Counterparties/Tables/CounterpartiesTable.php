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

namespace App\Filament\Resources\Counterparties\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CounterpartiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('app.counterparties.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('registration_number')
                    ->label(__('app.counterparties.registration_number'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('vat_number')
                    ->label(__('app.counterparties.vat_number'))
                    ->searchable(),
                TextColumn::make('city')
                    ->label(__('app.counterparties.city'))
                    ->searchable()
                    ->toggleable(),
                IconColumn::make('is_customer')
                    ->label(__('app.counterparties.is_customer'))
                    ->boolean(),
                IconColumn::make('is_supplier')
                    ->label(__('app.counterparties.is_supplier'))
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label(__('app.counterparties.is_active'))
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('customers')
                    ->label(__('app.counterparties.customers'))
                    ->query(fn (Builder $query): Builder => $query->where('is_customer', true)),
                Filter::make('suppliers')
                    ->label(__('app.counterparties.suppliers'))
                    ->query(fn (Builder $query): Builder => $query->where('is_supplier', true)),
                TernaryFilter::make('is_active')
                    ->label(__('app.counterparties.is_active'))
                    ->default(true),
            ])
            ->defaultSort('name')
            ->recordActions([
                DeleteAction::make()
                    ->iconButton()
                    ->tooltip(fn (DeleteAction $action): string => $action->getLabel()),
                EditAction::make()
                    ->iconButton()
                    ->tooltip(fn (EditAction $action): string => $action->getLabel()),
            ]);
    }
}
