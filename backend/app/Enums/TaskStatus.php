<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TaskStatus: string implements HasColor, HasLabel
{
    case New = 'new';
    case InProgress = 'in_progress';
    case OnReview = 'on_review';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'Новая',
            self::InProgress => 'В работе',
            self::OnReview => 'На проверке',
            self::Done => 'Выполнена',
            self::Cancelled => 'Отменена',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'gray',
            self::InProgress => 'info',
            self::OnReview => 'warning',
            self::Done => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** Statuses after which a task no longer needs reminders. */
    public function isClosed(): bool
    {
        return in_array($this, [self::Done, self::Cancelled], true);
    }

    /** @return list<self> */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => ! $s->isClosed()));
    }

    /** Statuses an assignee may set on their own task (cancelling is a manager decision). */
    public static function forAssignee(): array
    {
        return [self::InProgress, self::OnReview, self::Done];
    }
}
