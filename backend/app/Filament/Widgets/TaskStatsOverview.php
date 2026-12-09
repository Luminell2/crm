<?php

namespace App\Filament\Widgets;

use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TaskStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    /** All five in one row on desktop instead of the default 3 + 2. */
    protected int|array|null $columns = ['@md' => 2, '@xl' => 5, '!@lg' => 5];

    protected function getStats(): array
    {
        $visible = fn () => Task::query()->visibleTo(auth()->user());
        // Each card opens the matching tab of the task list.
        $tab = fn (string $key) => TaskResource::getUrl('index', ['tab' => $key]);

        return [
            Stat::make('Открытые', $visible()->open()->count())
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->description('Активные сейчас')
                ->url($tab('open')),
            Stat::make('Просрочены', $visible()->open()->whereNotNull('due_at')->where('due_at', '<', now())->count())
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color('danger')
                ->description('Не выполнены в срок')
                ->url($tab('overdue')),
            Stat::make('На проверке', $visible()->where('status', TaskStatus::OnReview)->count())
                ->icon(Heroicon::OutlinedEye)
                ->color('warning')
                ->description('Ждут вашего решения')
                ->url($tab('review')),
            Stat::make('Общие, не взяты', $visible()->open()->shared()->count())
                ->icon(Heroicon::OutlinedUserGroup)
                ->description('Ждут исполнителя из команды')
                ->url($tab('shared')),
            Stat::make('Выполнено', $visible()->where('status', TaskStatus::Done)->where('completed_at', '>=', now()->subDays(7))->count())
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->description('За последние 7 дней')
                ->url($tab('done')),
        ];
    }
}
