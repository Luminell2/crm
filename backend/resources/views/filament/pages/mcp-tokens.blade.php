<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">Подключение ИИ-агентов (MCP)</x-slot>
            <x-slot name="description">
                Эндпоинт Streamable HTTP: <code class="font-mono text-sm">{{ $this->getMcpUrl() }}</code>.
                Токен действует 90 дней и наследует права вашей учётной записи.
            </x-slot>

            @if ($this->plainTextToken)
                <div
                    x-data="{ copiedToken: false, copiedJson: false }"
                    class="rounded-xl border border-emerald-500/40 bg-emerald-50/60 dark:bg-emerald-950/30 p-4 space-y-4"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <div class="font-semibold text-emerald-800 dark:text-emerald-200">
                                Токен «{{ $this->createdTokenName }}» создан — сохраните его сейчас
                            </div>
                            <div class="text-xs text-emerald-700/80 dark:text-emerald-300/80 mt-1">
                                В целях безопасности повторно показать токен будет невозможно.
                            </div>
                        </div>
                        <x-filament::button size="xs" color="gray" wire:click="dismissToken">
                            Скрыть
                        </x-filament::button>
                    </div>

                    <div class="space-y-2">
                        <div class="text-xs font-medium text-gray-600 dark:text-gray-300">Bearer-токен</div>
                        <div class="flex items-center gap-2">
                            <code class="flex-1 overflow-x-auto rounded-lg bg-white dark:bg-gray-900 px-3 py-2 font-mono text-xs border border-gray-200 dark:border-gray-700">{{ $this->plainTextToken }}</code>
                            <x-filament::button
                                size="sm"
                                color="primary"
                                x-on:click="navigator.clipboard.writeText(@js($this->plainTextToken)); copiedToken = true; setTimeout(() => copiedToken = false, 2000)"
                            >
                                <span x-show="!copiedToken">Копировать</span>
                                <span x-show="copiedToken" x-cloak>Скопировано</span>
                            </x-filament::button>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium text-gray-600 dark:text-gray-300">Готовый JSON-конфиг (Claude Desktop / Cursor)</span>
                            <x-filament::button
                                size="xs"
                                color="gray"
                                x-on:click="navigator.clipboard.writeText(@js($this->getSnippetJson())); copiedJson = true; setTimeout(() => copiedJson = false, 2000)"
                            >
                                <span x-show="!copiedJson">Копировать JSON</span>
                                <span x-show="copiedJson" x-cloak>Скопировано</span>
                            </x-filament::button>
                        </div>
                        <pre class="overflow-x-auto rounded-lg bg-white dark:bg-gray-900 p-3 font-mono text-xs border border-gray-200 dark:border-gray-700">{{ $this->getSnippetJson() }}</pre>
                    </div>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Активные MCP-токены</x-slot>

            @php($tokens = $this->getTokens())
            @if ($tokens->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Выпущенных MCP-токенов пока нет. Нажмите «Создать MCP-токен» в правом верхнем углу.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700 text-xs uppercase text-gray-500">
                                <th class="py-2 pr-4">Название</th>
                                <th class="py-2 pr-4">Создан</th>
                                <th class="py-2 pr-4">Последнее использование</th>
                                <th class="py-2 pr-4">Истекает</th>
                                <th class="py-2 text-right">Действие</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                            @foreach ($tokens as $token)
                                <tr>
                                    <td class="py-3 pr-4 font-medium">{{ $token['name'] }}</td>
                                    <td class="py-3 pr-4 text-gray-500">{{ $token['created_at'] }}</td>
                                    <td class="py-3 pr-4 text-gray-500">{{ $token['last_used_at'] }}</td>
                                    <td class="py-3 pr-4 text-gray-500">{{ $token['expires_at'] }}</td>
                                    <td class="py-3 text-right">
                                        <x-filament::button
                                            size="xs"
                                            color="danger"
                                            outlined
                                            wire:click="revokeToken({{ $token['id'] }})"
                                            wire:confirm="Отозвать токен «{{ $token['name'] }}»? Агент сразу потеряет доступ."
                                        >
                                            Отозвать
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
