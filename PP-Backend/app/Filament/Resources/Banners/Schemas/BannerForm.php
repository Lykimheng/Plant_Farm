<?php

namespace App\Filament\Resources\Banners\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class BannerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Image')
                    ->schema([
                        FileUpload::make('image')
                            ->image()
                            ->required()
                            ->disk('banners')         // stores the bare filename
                            ->visibility('public')
                            ->imagePreviewHeight('180')
                            ->maxSize(5120)
                            ->getUploadedFileNameForStorageUsing(
                                fn ($file) => Str::slug(
                                    pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)
                                ).'-'.Str::random(6).'.'.$file->getClientOriginalExtension()
                            )
                            ->helperText('Wide, 16:9 (for example 1600 × 900). The app trims the edges of any other shape.'),
                    ]),

                Section::make('Banner')
                    ->schema([
                        TextInput::make('description')
                            ->required()
                            ->maxLength(150)
                            ->helperText('VoiceOver reads this to customers who can\'t see the image, so repeat what the banner says.'),

                        Select::make('plant_id')
                            ->label('Opens plant')
                            ->relationship('plant', 'name')
                            ->searchable()
                            ->preload()
                            ->placeholder('Nothing')
                            ->helperText('Optional. Tapping the banner opens this plant\'s page.'),

                        Toggle::make('is_active')
                            ->label('Show in the app')
                            ->default(true),
                    ]),
            ]);
    }
}
