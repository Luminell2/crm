<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskWorkflow;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class ViewTask extends ViewRecord
{
    protected static string $resource = TaskResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('accept')
                ->label('Принять в работу')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(function (): bool {
                    /** @var Task $task */
                    $task = $this->getRecord();
                    /** @var User|null $user */
                    $user = auth()->user();

                    return $user !== null
                        && $user->can('accept', $task)
                        && ($task->assignee_id !== $user->id || $task->status === TaskStatus::New);
                })
                ->action(function (): void {
                    /** @var Task $task */
                    $task = $this->getRecord();
                    /** @var User $user */
                    $user = auth()->user();

                    try {
                        app(TaskWorkflow::class)->accept($task, $user);
                    } catch (ValidationException $e) {
                        Notification::make()->title('Не удалось принять задачу')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    $this->record->refresh();
                    $this->refreshFormData(['status', 'assignee_id', 'accepted_at']);

                    Notification::make()->title('Задача принята в работу')->success()->send();
                }),
            Action::make('changeStatus')
                ->label('Сменить статус')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('primary')
                ->visible(function (): bool {
                    /** @var Task $task */
                    $task = $this->getRecord();
                    /** @var User|null $user */
                    $user = auth()->user();

                    if ($user === null || ! $user->can('changeStatus', $task)) {
                        return false;
                    }

                    return $user->can('update', $task) || $task->status !== TaskStatus::Cancelled;
                })
                ->schema(function (): array {
                    /** @var Task $task */
                    $task = $this->getRecord();
                    /** @var User $user */
                    $user = auth()->user();
                    $statuses = $user->can('update', $task) ? TaskStatus::cases() : TaskStatus::forAssignee();
                    $options = [];
                    foreach ($statuses as $status) {
                        $options[$status->value] = $status->getLabel();
                    }

                    return [
                        Select::make('status')
                            ->label('Новый статус')
                            ->options($options)
                            ->default($task->status->value)
                            ->required(),
                    ];
                })
                ->action(function (array $data): void {
                    /** @var Task $task */
                    $task = $this->getRecord();
                    /** @var User $user */
                    $user = auth()->user();

                    try {
                        $status = TaskStatus::from((string) $data['status']);
                        app(TaskWorkflow::class)->changeStatus($task, $user, $status);
                    } catch (ValidationException $e) {
                        Notification::make()->title('Не удалось сменить статус')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    $this->record->refresh();
                    $this->refreshFormData(['status', 'completed_at']);

                    Notification::make()->title("Статус изменён на «{$status->getLabel()}»")->success()->send();
                }),
            EditAction::make(),
        ];
    }
}
