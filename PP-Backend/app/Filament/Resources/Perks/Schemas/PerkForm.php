<?php

namespace App\Filament\Resources\Perks\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PerkForm
{
    /** Names from Apple's SF Symbols, drawn by the app as they are, so a new one only has to be added here. */
    public const ICONS = [
        'checkmark.seal.fill' => 'Badge',
        'ticket'              => 'Ticket',
        'truck.box'           => 'Truck',
        'gift'                => 'Gift',
        'tag'                 => 'Price tag',
        'percent'             => 'Percent',
        'star'                => 'Star',
        'heart'               => 'Heart',
        'leaf'                => 'Leaf',
        'clock'               => 'Clock',
        'phone'               => 'Phone',
        'shield'              => 'Shield',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Text')
                    ->description('This is only text. It doesn\'t change prices or delivery fees, so only promise what the shop really gives.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('title')
                            ->required()
                            ->maxLength(60),

                        TextInput::make('title_km')
                            ->label('Title in Khmer')
                            ->maxLength(60),

                        TextInput::make('subtitle')
                            ->required()
                            ->maxLength(150),

                        TextInput::make('subtitle_km')
                            ->label('Subtitle in Khmer')
                            ->maxLength(150)
                            ->helperText('Where the Khmer is empty, customers using the app in Khmer see the English.'),
                    ]),

                Section::make('Card')
                    ->columnSpanFull()
                    ->schema([
                        Select::make('icon')
                            ->options(self::ICONS)
                            ->required(),

                        Toggle::make('is_active')
                            ->label('Show in the app')
                            ->default(true),
                    ]),
            ]);
    }
}
