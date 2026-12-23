<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use App\Services\Deliveries;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(100),

                TextInput::make('email')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(150),

                TextInput::make('password')
                    ->password()
                    ->revealable()
                    // only overwrite the stored hash when a new value is typed
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->required(fn (string $operation) => $operation === 'create')
                    ->helperText(fn (string $operation) => $operation === 'edit' ? 'Leave blank to keep the current password.' : null),

                TextInput::make('location')
                    // the column can be empty but not null, and a driver has no use for it
                    ->dehydrateStateUsing(fn (?string $state) => (string) $state)
                    ->maxLength(100),

                Select::make('role')
                    ->options(User::ROLES)
                    ->default('customer')
                    ->required()
                    ->native(false)
                    // changing your own role would lock you out of this page
                    ->disabled(fn (?User $record) => $record?->is(auth()->user()) ?? false)
                    ->helperText('Admins sign in here. Drivers sign in at /driver, and customers see the first word of their name.')
                    ->rule(fn (?User $record) => function (string $attribute, $value, Closure $fail) use ($record) {
                        if ($record?->isDriver() && $value !== 'driver' && $problem = app(Deliveries::class)->unfinishedBusiness($record)) {
                            $fail($problem);
                        }
                    }),
            ]);
    }
}
