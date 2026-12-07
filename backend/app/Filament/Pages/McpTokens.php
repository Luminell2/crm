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
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class McpTokens extends Page implements HasTable
{
    use InteractsWithTable;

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

    public function table(Table $table): Table
    {
        return $table
            ->heading('Активные MCP-токены')
            ->description('Отзыв токена сразу лишает ИИ-агента доступа и не разлогинивает вас в приложении.')
            ->query($this->tokensQuery())
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Название')
                    ->icon(Heroicon::OutlinedKey)
                    ->weight('semibold')
                    ->formatStateUsing(fn (string $state): string => Str::after($state, McpTokenController::NAME_PREFIX))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Создан')
                    ->dateTime('d.m.Y H:i', config('app.timezone'))
                    ->sortable(),
                TextColumn::make('last_used_at')
                    ->label('Последнее использование')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state
                        ? $state->timezone(config('app.timezone'))->format('d.m.Y H:i')
                        : 'Не использовался')
                    ->placeholder('Не использовался')
                    ->color(fn ($state): string => $state ? 'success' : 'gray')
                    ->sortable(),
                TextColumn::make('expires_at')
                    ->label('Истекает')
                    ->badge()
                    ->date('d.m.Y', config('app.timezone'))
                    ->placeholder('Бессрочно')
                    ->color(fn ($state): string => match (true) {
                        $state === null => 'gray',
                        $state->isPast() => 'danger',
                        $state->lessThan(now()->addDays(7)) => 'warning',
                        default => 'info',
                    })
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label('Отозвать')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (PersonalAccessToken $record): string => 'Отозвать токен «'.Str::after($record->name, McpTokenController::NAME_PREFIX).'»?')
                    ->modalDescription('ИИ-агент, использующий этот токен, сразу потеряет доступ к CRM.')
                    ->modalSubmitActionLabel('Отозвать')
                    ->action(function (PersonalAccessToken $record): void {
                        /** @var User $user */
                        $user = auth()->user();

                        $deleted = $user->tokens()
                            ->where('id', $record->id)
                            ->where('name', 'like', McpTokenController::NAME_PREFIX.'%')
                            ->delete();

                        if ($deleted > 0) {
                            Notification::make()
                                ->title('Токен отозван')
                                ->success()
                                ->send();
                        }
                    }),
            ])
            ->emptyStateHeading('Активных MCP-токенов пока нет')
            ->emptyStateDescription('Нажмите «Создать MCP-токен» в правом верхнем углу, чтобы подключить Claude Desktop, Cursor или другого агента.')
            ->emptyStateIcon(Heroicon::OutlinedKey);
    }

    public function dismissToken(): void
    {
        $this->plainTextToken = null;
        $this->createdTokenName = null;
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

    /**
     * @return Builder<PersonalAccessToken>
     */
    private function tokensQuery(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return PersonalAccessToken::query()
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->getKey())
            ->where('name', 'like', McpTokenController::NAME_PREFIX.'%');
    }
}
