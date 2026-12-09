<?php

namespace App\Notifications;

use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Services\FcmClient;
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

    protected function sendsPush(): bool
    {
        return true;
    }

    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if ($this->sendsMail() && $notifiable->email) {
            $channels[] = 'mail';
        }

        if (
            $this->sendsPush()
            && $notifiable instanceof User
            && app(FcmClient::class)->isConfigured()
            && $notifiable->deviceTokens()->exists()
        ) {
            $channels[] = FcmChannel::class;
        }

        return $channels;
    }

    /** @return array{title: string, body: string, data: array<string, string>, click_url: string} */
    public function toFcm(object $notifiable): array
    {
        return [
            'title' => $this->subject(),
            'body' => $this->message(),
            'data' => [
                'type' => $this->type(),
                'task_id' => (string) $this->task->id,
                'priority' => $this->task->priority->value,
                'route' => '/tasks/'.$this->task->id,
            ],
            'click_url' => rtrim((string) config('crm.frontend_url'), '/').'/#/tasks/'.$this->task->id,
        ];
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
        $deadlineLine = match (true) {
            $this->task->due_at !== null => 'Срок: '.$this->task->due_at->timezone(config('app.timezone'))->format('d.m.Y H:i'),
            $this->task->relevant_until !== null => 'Актуально до: '.$this->task->relevant_until->format('d.m.Y'),
            default => 'Срок: без дедлайна (бэклог)',
        };

        return (new MailMessage)
            ->subject($this->subject().': '.$this->task->title)
            ->greeting('Здравствуйте, '.$notifiable->name.'!')
            ->line($this->message())
            ->line($deadlineLine)
            ->line('Приоритет: '.$this->task->priority->getLabel())
            ->action('Открыть задачу', rtrim(config('crm.frontend_url'), '/').'/#/tasks/'.$this->task->id);
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type();
    }
}
