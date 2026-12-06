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

namespace App\Filament\Resources\Counterparties\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CounterpartyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('app.counterparties.name'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('registration_number')
                            ->label(__('app.counterparties.registration_number'))
                            ->maxLength(255),
                        TextInput::make('vat_number')
                            ->label(__('app.counterparties.vat_number'))
                            ->maxLength(255),
                        Toggle::make('is_customer')
                            ->label(__('app.counterparties.is_customer')),
                        Toggle::make('is_supplier')
                            ->label(__('app.counterparties.is_supplier')),
                        Toggle::make('is_active')
                            ->label(__('app.counterparties.is_active'))
                            ->default(true),
                    ]),
                Section::make(__('app.counterparties.address_section'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('address')
                            ->label(__('app.counterparties.address'))
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('city')
                            ->label(__('app.counterparties.city'))
                            ->maxLength(255),
                        TextInput::make('postal_code')
                            ->label(__('app.counterparties.postal_code'))
                            ->maxLength(32),
                        Select::make('country')
                            ->label(__('app.counterparties.country'))
                            ->options(fn (): array => self::countryOptions())
                            ->searchable(),
                    ]),
                Section::make(__('app.counterparties.contact_section'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('email')
                            ->label(__('app.counterparties.email'))
                            ->email()
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label(__('app.counterparties.phone'))
                            ->tel()
                            ->maxLength(255),
                        TextInput::make('bank_account')
                            ->label(__('app.counterparties.bank_account'))
                            ->maxLength(255),
                        Textarea::make('notes')
                            ->label(__('app.counterparties.notes'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * ISO 3166-1 alpha-2 codes mapped to country names in the current locale.
     *
     * @return array<string, string>
     */
    private static function countryOptions(): array
    {
        $names = [];

        foreach (\ResourceBundle::create(app()->getLocale(), 'ICUDATA-region')['Countries'] ?? [] as $code => $name) {
            if (strlen($code) === 2 && ctype_alpha($code)) {
                $names[$code] = $name;
            }
        }

        asort($names);

        return $names;
    }
}
