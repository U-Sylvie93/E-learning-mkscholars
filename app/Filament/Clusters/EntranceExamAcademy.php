<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

class EntranceExamAcademy extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $navigationLabel = 'Entrance Exam Academy';

    protected static ?string $slug = 'entrance-exam-academy';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
