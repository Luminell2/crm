<?php

namespace App\Mcp\Prompts;

use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('daily-briefing')]
#[Description('Generate a structured daily CRM standup briefing covering overdue tasks, today deadlines, shared team tasks, and unread notifications.')]
class DailyBriefingPrompt extends Prompt
{
    /**
     * @return array<int, Response>
     */
    public function handle(Request $request): array
    {
        $data = $request->validate([
            'focus' => ['nullable', Rule::in(['all', 'overdue', 'team'])],
        ]);

        $focus = $data['focus'] ?? 'all';

        $focusInstruction = match ($focus) {
            'overdue' => 'Сфокусируйся прежде всего на просроченных задачах и предложи конкретные шаги по эскалации или переносу сроков.',
            'team' => 'Сфокусируйся на общих задачах команды без исполнителя и распределении нагрузки между сотрудниками.',
            default => 'Дай полную сводку: просрочки, задачи на сегодня, общие задачи команды и важные непрочитанные уведомления.',
        };

        return [
            Response::text(
                'Ты — ассистент CRM-системы управления задачами. Используй доступные MCP-инструменты '
                .'(crm://summary, list-tasks, list-notifications, list-directory), чтобы собрать актуальные данные '
                .'и не придумывать факты.'
            )->asAssistant(),
            Response::text(
                "Подготовь краткий ежедневный брифинг по текущим задачам в CRM.\n"
                ."{$focusInstruction}\n"
                .'В конце предложи 2–3 конкретных действия, которые я могу подтвердить для выполнения через MCP-инструменты.'
            ),
        ];
    }

    /**
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(
                name: 'focus',
                description: 'Briefing focus: all (default), overdue, or team.',
                required: false,
            ),
        ];
    }
}
