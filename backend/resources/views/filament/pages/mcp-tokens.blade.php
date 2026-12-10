<x-filament-panels::page>
    <style>
        .mcp-stack {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }
        .mcp-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }
        .mcp-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.25rem 0.625rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
            background: rgba(13, 116, 128, 0.08);
            color: #0d7480;
            border: 1px solid rgba(13, 116, 128, 0.18);
        }
        .dark .mcp-pill {
            background: rgba(20, 184, 166, 0.14);
            color: #5eead4;
            border-color: rgba(20, 184, 166, 0.28);
        }
        .mcp-field-label {
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.02em;
            color: #475569;
            margin-bottom: 0.375rem;
        }
        .dark .mcp-field-label {
            color: #94a3b8;
        }
        .mcp-copy-row {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            flex-wrap: wrap;
        }
        .mcp-code-box {
            flex: 1;
            min-width: 220px;
            padding: 0.625rem 0.875rem;
            border-radius: 0.5rem;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.8125rem;
            color: #0f172a;
            overflow-x: auto;
            white-space: nowrap;
            user-select: all;
        }
        .dark .mcp-code-box {
            background: #0f172a;
            border-color: #334155;
            color: #e2e8f0;
        }
        .mcp-alert {
            margin-top: 1.25rem;
            padding: 1.25rem;
            border-radius: 0.75rem;
            background: rgba(13, 116, 128, 0.05);
            border: 1px solid rgba(13, 116, 128, 0.28);
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        .dark .mcp-alert {
            background: rgba(13, 116, 128, 0.14);
            border-color: rgba(45, 212, 191, 0.32);
        }
        .mcp-alert-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
        }
        .mcp-alert-title {
            font-size: 0.9375rem;
            font-weight: 600;
            color: #0f172a;
        }
        .dark .mcp-alert-title {
            color: #f8fafc;
        }
        .mcp-alert-sub {
            font-size: 0.8125rem;
            color: #475569;
            margin-top: 0.125rem;
        }
        .dark .mcp-alert-sub {
            color: #cbd5e1;
        }
        .mcp-json-card {
            border-radius: 0.625rem;
            overflow: hidden;
            border: 1px solid #334155;
            background: #0f172a;
        }
        .mcp-json-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.5rem 0.875rem;
            background: #1e293b;
            border-bottom: 1px solid #334155;
            font-size: 0.75rem;
            font-weight: 500;
            color: #cbd5e1;
        }
        .mcp-json-pre {
            margin: 0;
            padding: 0.875rem 1rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.8125rem;
            line-height: 1.55;
            color: #e2e8f0;
            overflow-x: auto;
        }
        .mcp-tabs {
            display: inline-flex;
            flex-wrap: wrap;
            gap: 0.375rem;
            padding: 0.25rem;
            border-radius: 0.625rem;
            background: rgba(15, 23, 42, 0.06);
            width: fit-content;
        }
        .dark .mcp-tabs {
            background: rgba(255, 255, 255, 0.06);
        }
        .mcp-tab-btn {
            padding: 0.375rem 0.75rem;
            border-radius: 0.5rem;
            font-size: 0.8125rem;
            font-weight: 600;
            color: #475569;
            background: transparent;
            border: none;
            cursor: pointer;
            transition: background 120ms ease, color 120ms ease;
        }
        .mcp-tab-btn.is-active {
            background: #ffffff;
            color: #0d7480;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
        }
        .dark .mcp-tab-btn {
            color: #94a3b8;
        }
        .dark .mcp-tab-btn.is-active {
            background: #1e293b;
            color: #5eead4;
        }
        .mcp-cmd-pre {
            margin: 0;
            padding: 0.75rem 1rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.75rem;
            line-height: 1.5;
            color: #e2e8f0;
            white-space: pre-wrap;
            word-break: break-all;
        }
    </style>

    <div
        class="mcp-stack"
        x-data="{
            copied: '',
            clientTab: 'codex',
            codexOs: 'mac',
            copy(text, key) {
                const done = () => {
                    this.copied = key;
                    setTimeout(() => { if (this.copied === key) this.copied = ''; }, 2000);
                };
                const fallback = () => {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.setAttribute('readonly', '');
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                    done();
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(done).catch(fallback);
                } else {
                    fallback();
                }
            }
        }"
    >
        <x-filament::section>
            <x-slot name="heading">Подключение ИИ-агентов (MCP)</x-slot>
            <x-slot name="description">
                Используйте Streamable HTTP эндпоинт для подключения Claude Desktop, Cursor, ChatGPT или n8n.
                Токен наследует права вашей учётной записи.
            </x-slot>

            <div class="mcp-meta">
                <span class="mcp-pill">Streamable HTTP</span>
                <span class="mcp-pill">Bearer-авторизация</span>
                <span class="mcp-pill">Срок действия: 90 дней</span>
                <span class="mcp-pill">13 инструментов · 1 ресурс · 1 промпт</span>
            </div>

            <div class="mcp-field-label">URL эндпоинта</div>
            <div class="mcp-copy-row">
                <code x-ref="mcpUrl" class="mcp-code-box">{{ $this->getMcpUrl() }}</code>
                <x-filament::button
                    size="sm"
                    color="gray"
                    x-on:click="copy($refs.mcpUrl.textContent.trim(), 'url')"
                >
                    <span x-show="copied !== 'url'">Копировать URL</span>
                    <span x-show="copied === 'url'" x-cloak>Скопировано ✓</span>
                </x-filament::button>
            </div>

            @if ($this->plainTextToken)
                <div class="mcp-alert">
                    <div class="mcp-alert-header">
                        <div>
                            <div class="mcp-alert-title">
                                Токен «{{ $this->createdTokenName }}» выпущен — сохраните его сейчас
                            </div>
                            <div class="mcp-alert-sub">
                                В целях безопасности повторно показать секретное значение токена будет невозможно.
                            </div>
                        </div>
                        <x-filament::button size="xs" color="gray" wire:click="dismissToken">
                            Скрыть
                        </x-filament::button>
                    </div>

                    <div>
                        <div class="mcp-field-label">Bearer-токен</div>
                        <div class="mcp-copy-row">
                            <code x-ref="mcpToken" class="mcp-code-box">{{ $this->plainTextToken }}</code>
                            <x-filament::button
                                size="sm"
                                color="primary"
                                x-on:click="copy($refs.mcpToken.textContent.trim(), 'token')"
                            >
                                <span x-show="copied !== 'token'">Копировать токен</span>
                                <span x-show="copied === 'token'" x-cloak>Скопировано ✓</span>
                            </x-filament::button>
                        </div>
                    </div>

                    <div class="mcp-tabs">
                        <button
                            type="button"
                            class="mcp-tab-btn"
                            :class="{ 'is-active': clientTab === 'codex' }"
                            x-on:click="clientTab = 'codex'"
                        >
                            Codex (App / CLI)
                        </button>
                        <button
                            type="button"
                            class="mcp-tab-btn"
                            :class="{ 'is-active': clientTab === 'json' }"
                            x-on:click="clientTab = 'json'"
                        >
                            Claude / Cursor / Antigravity (JSON)
                        </button>
                    </div>

                    <div x-show="clientTab === 'codex'" class="mcp-stack" style="gap: 0.875rem;">
                        <div class="mcp-json-card">
                            <div class="mcp-json-bar">
                                <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                                    <span>Установка в 1 команду (пропишет ~/.codex/config.toml сама)</span>
                                    <button
                                        type="button"
                                        class="mcp-tab-btn"
                                        style="padding: 0.2rem 0.5rem; font-size: 0.75rem;"
                                        :class="{ 'is-active': codexOs === 'mac' }"
                                        x-on:click="codexOs = 'mac'"
                                    >
                                        Mac / Linux
                                    </button>
                                    <button
                                        type="button"
                                        class="mcp-tab-btn"
                                        style="padding: 0.2rem 0.5rem; font-size: 0.75rem;"
                                        :class="{ 'is-active': codexOs === 'win' }"
                                        x-on:click="codexOs = 'win'"
                                    >
                                        Windows
                                    </button>
                                </div>
                                <x-filament::button
                                    size="xs"
                                    color="primary"
                                    x-on:click="copy(codexOs === 'mac' ? $refs.codexMac.textContent.trim() : $refs.codexWin.textContent.trim(), 'codex-cmd')"
                                >
                                    <span x-show="copied !== 'codex-cmd'">Копировать команду</span>
                                    <span x-show="copied === 'codex-cmd'" x-cloak>Скопировано ✓</span>
                                </x-filament::button>
                            </div>
                            <pre x-show="codexOs === 'mac'" x-ref="codexMac" class="mcp-cmd-pre">{{ $this->getCodexMacCommand() }}</pre>
                            <pre x-show="codexOs === 'win'" x-cloak x-ref="codexWin" class="mcp-cmd-pre">{{ $this->getCodexWindowsCommand() }}</pre>
                        </div>

                        <div class="mcp-json-card">
                            <div class="mcp-json-bar">
                                <span>Или вручную в ~/.codex/config.toml (TOML)</span>
                                <x-filament::button
                                    size="xs"
                                    color="gray"
                                    x-on:click="copy($refs.codexToml.textContent, 'codex-toml')"
                                >
                                    <span x-show="copied !== 'codex-toml'">Копировать TOML</span>
                                    <span x-show="copied === 'codex-toml'" x-cloak>Скопировано ✓</span>
                                </x-filament::button>
                            </div>
                            <pre x-ref="codexToml" class="mcp-json-pre">{{ $this->getCodexToml() }}</pre>
                        </div>
                    </div>

                    <div x-show="clientTab === 'json'" x-cloak class="mcp-json-card">
                        <div class="mcp-json-bar">
                            <span>Готовый JSON-конфиг (Claude Desktop / Cursor / Antigravity)</span>
                            <x-filament::button
                                size="xs"
                                color="gray"
                                x-on:click="copy($refs.mcpJson.textContent, 'json')"
                            >
                                <span x-show="copied !== 'json'">Копировать JSON</span>
                                <span x-show="copied === 'json'" x-cloak>Скопировано ✓</span>
                            </x-filament::button>
                        </div>
                        <pre x-ref="mcpJson" class="mcp-json-pre">{{ $this->getSnippetJson() }}</pre>
                    </div>
                </div>
            @endif
        </x-filament::section>

        {{ $this->table }}
    </div>
</x-filament-panels::page>
