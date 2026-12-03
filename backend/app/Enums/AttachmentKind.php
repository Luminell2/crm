<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AttachmentKind: string implements HasLabel
{
    /** Material attached when the task is set (specs, screenshots). */
    case Attachment = 'attachment';
    /** Work result uploaded by the assignee. */
    case Result = 'result';

    public function getLabel(): string
    {
        return match ($this) {
            self::Attachment => 'Материалы задачи',
            self::Result => 'Результат',
        };
    }
}
