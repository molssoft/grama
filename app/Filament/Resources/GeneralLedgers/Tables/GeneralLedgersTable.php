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

namespace App\Filament\Resources\GeneralLedgers\Tables;

use App\Enums\GeneralLedgerStatus;
use App\Models\GeneralLedger;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use LogicException;

class GeneralLedgersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')
                    ->label(__('app.general_ledger.number'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('date')
                    ->label(__('app.general_ledger.date'))
                    ->date()
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('app.general_ledger.status'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('reference')
                    ->label(__('app.general_ledger.reference'))
                    ->searchable(),
                TextColumn::make('description')
                    ->label(__('app.general_ledger.description'))
                    ->limit(60)
                    ->searchable(),
                TextColumn::make('lines_sum_debit')
                    ->label(__('app.general_ledger.total'))
                    ->sum('lines', 'debit')
                    ->numeric(2),
            ])
            ->defaultSort('date', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label(__('app.general_ledger.status'))
                    ->options(GeneralLedgerStatus::class),
            ])
            ->recordActions([
                Action::make('post')
                    ->label(__('app.general_ledger.post'))
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->iconButton()
                    ->tooltip(__('app.general_ledger.post'))
                    ->requiresConfirmation()
                    ->modalDescription(__('app.general_ledger.post_confirmation'))
                    ->authorize('post')
                    ->action(function (GeneralLedger $record): void {
                        try {
                            $record->post(auth()->user());
                        } catch (LogicException) {
                            Notification::make()->title(__('app.general_ledger.cannot_post'))->danger()->send();

                            return;
                        }

                        Notification::make()->title(__('app.general_ledger.posted'))->success()->send();
                    }),
                ViewAction::make()
                    ->visible(fn (GeneralLedger $record): bool => $record->isPosted())
                    ->iconButton()
                    ->tooltip(fn (ViewAction $action): string => $action->getLabel()),
                DeleteAction::make()
                    ->iconButton()
                    ->tooltip(fn (DeleteAction $action): string => $action->getLabel()),
                EditAction::make()
                    ->iconButton()
                    ->tooltip(fn (EditAction $action): string => $action->getLabel()),
            ]);
    }
}
