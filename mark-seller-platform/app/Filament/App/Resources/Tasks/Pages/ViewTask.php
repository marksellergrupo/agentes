<?php

namespace App\Filament\App\Resources\Tasks\Pages;

use App\Filament\App\Resources\Tasks\TaskResource;
use App\Filament\Resources\Tasks\Pages\ViewTask as AdminViewTask;

class ViewTask extends AdminViewTask
{
    protected static string $resource = TaskResource::class;
}
