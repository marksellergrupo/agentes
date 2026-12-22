<?php

namespace App\Filament\App\Resources\Tasks\Pages;

use App\Filament\App\Resources\Tasks\TaskResource;
use App\Filament\Resources\Tasks\Pages\ListTasks as AdminListTasks;

class ListTasks extends AdminListTasks
{
    protected static string $resource = TaskResource::class;
}
