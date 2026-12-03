<?php

namespace App\Notifications;

use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Common shape for every task notification: stored in the database for the
 * in-app feed (Flutter + Filament) and, where it matters, sent by e-mail.
 */
abstract class TaskNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Task $task)
    {
        $this->afterCommit();
    }

    /** Machine-readable type the Flutter app switches on. */
    abstract public function type(): string;

    abstract public function subject(): string;

    abstract public function message(): string;

    protected function sendsMail(): bool
    {
        return true;
    }

    public function via(object $notifiable): array
    {
        return $this->sendsMail() && $notifiable->email ? ['database', 'mail'] : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        // Filament's bell reads its own keys (format, title, body, icon, actions);
        // the API feed keeps reading type/title/message below.
        return [
            ...$this->filamentMessage($notifiable),
            'type' => $this->type(),
            'task_id' => $this->task->id,
            'task_title' => $this->task->title,
            'title' => $this->subject(),
            'message' => $this->message(),
            'due_at' => $this->task->due_at?->toIso8601String(),
            'priority' => $this->task->priority->value,
        ];
    }

    /** @return array<string, mixed> */
    protected function filamentMessage(object $notifiable): array
    {
        [$icon, $color] = match (true) {
            str_starts_with($this->type(), 'task_overdue') => ['heroicon-o-exclamation-triangle', 'danger'],
            str_starts_with($this->type(), 'task_due') => ['heroicon-o-clock', 'warning'],
            $this->type() === 'task_commented' => ['heroicon-o-chat-bubble-left', 'info'],
            default => ['heroicon-o-clipboard-document-check', 'primary'],
        };

        // Filament renders title/body as sanitized HTML that still allows links,
        // images and inline styles; task titles and comments are user input.
        $notification = FilamentNotification::make()
            ->title(e($this->subject()))
            ->body(e($this->message()))
            ->icon($icon)
            ->iconColor($color);

        // Employees never open the admin panel, so only staff get a link into it.
        if ($notifiable instanceof User && $notifiable->canAccessPanel(Filament::getPanel('admin'))) {
            $notification->actions([
                Action::make('open')
                    ->label('Открыть задачу')
                    ->url(TaskResource::getUrl('view', ['record' => $this->task], panel: 'admin'))
                    ->markAsRead(),
            ]);
        }

        return $notification->getDatabaseMessage();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject().': '.$this->task->title)
            ->greeting('Здравствуйте, '.$notifiable->name.'!')
            ->line($this->message())
            ->line('Срок: '.$this->task->due_at->timezone(config('app.timezone'))->format('d.m.Y H:i'))
            ->line('Приоритет: '.$this->task->priority->getLabel())
            ->action('Открыть задачу', rtrim(config('crm.frontend_url'), '/').'/#/tasks/'.$this->task->id);
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type();
    }
}
