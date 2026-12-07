<?php

namespace App\Filament\Pages;

use App\Http\Controllers\Api\McpTokenController;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class McpTokens extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $navigationLabel = 'MCP-токены';

    protected static ?string $title = 'MCP-токены для ИИ-агентов';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.mcp-tokens';

    public ?string $plainTextToken = null;

    public ?string $createdTokenName = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createToken')
                ->label('Создать MCP-токен')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Новый MCP-токен')
                ->modalDescription('Подтвердите пароль, чтобы выпустить токен доступа к MCP-серверу от имени вашей учётной записи.')
                ->modalSubmitActionLabel('Выпустить токен')
                ->schema([
                    TextInput::make('name')
                        ->label('Название клиента')
                        ->placeholder('Claude Desktop, Cursor, n8n...')
                        ->required()
                        ->minLength(2)
                        ->maxLength(60),
                    TextInput::make('password')
                        ->label('Текущий пароль')
                        ->password()
                        ->revealable()
                        ->required(),
                ])
                ->action(function (array $data): void {
                    /** @var User $user */
                    $user = auth()->user();

                    if (! Hash::check((string) $data['password'], $user->password)) {
                        throw ValidationException::withMessages([
                            'mountedActions.0.data.password' => 'Неверный пароль.',
                        ]);
                    }

                    $label = trim((string) $data['name']);
                    $created = $user->createToken(
                        McpTokenController::NAME_PREFIX.$label,
                        ['mcp'],
                        now()->addDays(90),
                    );

                    $this->plainTextToken = $created->plainTextToken;
                    $this->createdTokenName = $label;

                    Notification::make()
                        ->title('MCP-токен выпущен')
                        ->body('Скопируйте его сейчас — повторно он не отобразится.')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function revokeToken(int $tokenId): void
    {
        /** @var User $user */
        $user = auth()->user();

        $deleted = $user->tokens()
            ->where('id', $tokenId)
            ->where('name', 'like', McpTokenController::NAME_PREFIX.'%')
            ->delete();

        if ($deleted > 0) {
            Notification::make()
                ->title('Токен отозван')
                ->success()
                ->send();
        }
    }

    public function dismissToken(): void
    {
        $this->plainTextToken = null;
        $this->createdTokenName = null;
    }

    /**
     * @return Collection<int, array{id: int, name: string, created_at: string, last_used_at: string, expires_at: string}>
     */
    public function getTokens(): Collection
    {
        /** @var User $user */
        $user = auth()->user();

        return $user->tokens()
            ->where('name', 'like', McpTokenController::NAME_PREFIX.'%')
            ->latest('id')
            ->get()
            ->map(fn (PersonalAccessToken $token) => [
                'id' => $token->id,
                'name' => Str::after($token->name, McpTokenController::NAME_PREFIX),
                'created_at' => $token->created_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') ?? '—',
                'last_used_at' => $token->last_used_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') ?? 'Не использовался',
                'expires_at' => $token->expires_at?->timezone(config('app.timezone'))->format('d.m.Y') ?? 'Бессрочно',
            ]);
    }

    public function getMcpUrl(): string
    {
        return url('/mcp/crm');
    }

    public function getSnippetJson(): ?string
    {
        if ($this->plainTextToken === null) {
            return null;
        }

        return json_encode([
            'mcpServers' => [
                'crm' => [
                    'url' => $this->getMcpUrl(),
                    'headers' => [
                        'Authorization' => 'Bearer '.$this->plainTextToken,
                    ],
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
