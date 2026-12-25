<?php

namespace App\Filament\Clusters\Locations\Resources\SpecialTimes\Pages;

use App\Filament\Clusters\Locations\Resources\SpecialTimes\SpecialTimeResource;
use Filament\Resources\Pages\ManageRecords;

class ManageSpecialTimes extends ManageRecords
{
    protected static string $resource = SpecialTimeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SpecialTimeResource::loadAction(),
        ];
    }
}
