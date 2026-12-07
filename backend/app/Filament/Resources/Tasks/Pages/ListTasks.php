<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Enums\TaskStatus;
use App\Filament\Pages\TasksKanban;
use App\Filament\Resources\Tasks\TaskResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListTasks extends ListRecords
{
    protected static string $resource = TaskResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kanbanView')
                ->label('Канбан')
                ->icon(Heroicon::OutlinedViewColumns)
                ->color('gray')
                ->url(TasksKanban::getUrl()),
            CreateAction::make(),
        ];
    }

    /** The questions a manager opens the list with, one click each; the dashboard links here by key. */
    public function getTabs(): array
    {
        $count = fn (callable $scope) => $scope(TaskResource::getEloquentQuery())->count();
        $overdue = fn (Builder $query) => $query->open()->where('due_at', '<', now());
        $review = fn (Builder $query) => $query->where('status', TaskStatus::OnReview);
        $shared = fn (Builder $query) => $query->open()->shared();

        return [
            'all' => Tab::make('Все'),
            'open' => Tab::make('Открытые')->modifyQueryUsing(fn (Builder $query) => $query->open()),
            'overdue' => Tab::make('Просроченные')
                ->modifyQueryUsing($overdue)
                ->badge($count($overdue) ?: null)
                ->badgeColor('danger'),
            'review' => Tab::make('На проверке')
                ->modifyQueryUsing($review)
                ->badge($count($review) ?: null)
                ->badgeColor('warning'),
            'shared' => Tab::make('Общие, не взяты')
                ->modifyQueryUsing($shared)
                ->badge($count($shared) ?: null),
            'done' => Tab::make('Выполненные')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', TaskStatus::Done)),
        ];
    }
}
