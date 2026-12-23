<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable(),
                TextColumn::make('location')->placeholder('—')->toggleable(),

                TextColumn::make('orders_count')
                    ->counts('orders')
                    ->label('Orders'),

                TextColumn::make('role')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => User::ROLES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'admin'  => 'primary',
                        'driver' => 'info',
                        default  => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Joined')
                    ->dateTime('M j, Y')
                    ->sortable(),
            ])
            ->defaultSort('id')
            ->filters([
                SelectFilter::make('role')->options(User::ROLES),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
