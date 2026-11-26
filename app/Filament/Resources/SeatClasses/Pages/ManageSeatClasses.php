<?php

namespace App\Filament\Resources\SeatClasses\Pages;

use App\Filament\Resources\SeatClasses\SeatClassResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSeatClasses extends ManageRecords
{
    protected static string $resource = SeatClassResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nueva clase'),
        ];
    }
}
