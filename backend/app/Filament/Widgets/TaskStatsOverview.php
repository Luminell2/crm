<?php

namespace App\Filament\Widgets;

use App\Enums\TaskStatus;
use App\Models\Task;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TaskStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    protected function getStats(): array
    {
        $visible = fn () => Task::query()->visibleTo(auth()->user());

        return [
            Stat::make('Открытые задачи', $visible()->open()->count()),
            Stat::make('Просрочены', $visible()->open()->where('due_at', '<', now())->count())
                ->color('danger')
                ->description('Не выполнены в срок'),
            Stat::make('Общие, не взяты', $visible()->open()->shared()->count())
                ->description('Ждут исполнителя из команды'),
            Stat::make('Выполнено за 7 дней', $visible()->where('status', TaskStatus::Done)->where('completed_at', '>=', now()->subDays(7))->count())
                ->color('success'),
        ];
    }
}
