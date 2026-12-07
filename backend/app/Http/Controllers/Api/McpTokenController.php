<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Self-service MCP access tokens (shown once on creation after password check).
 * Tokens are namespaced with "mcp:" so revoking them never terminates mobile/web sessions.
 */
class McpTokenController extends Controller
{
    public const NAME_PREFIX = 'mcp:';

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $tokens = $user->tokens()
            ->where('name', 'like', self::NAME_PREFIX.'%')
            ->latest('id')
            ->get()
            ->map(fn (PersonalAccessToken $token) => $this->formatToken($token))
            ->values();

        return response()->json([
            'data' => $tokens,
            'mcp_url' => url('/mcp/crm'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'password' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Неверный пароль.']);
        }

        $label = trim($data['name']);
        $created = $user->createToken(
            self::NAME_PREFIX.$label,
            ['mcp'],
            now()->addDays(90),
        );

        $mcpUrl = url('/mcp/crm');

        return response()->json([
            'data' => $this->formatToken($created->accessToken),
            'token' => $created->plainTextToken,
            'mcp_url' => $mcpUrl,
            'config' => [
                'mcpServers' => [
                    'crm' => [
                        'url' => $mcpUrl,
                        'headers' => [
                            'Authorization' => 'Bearer '.$created->plainTextToken,
                        ],
                    ],
                ],
            ],
        ], 201);
    }

    public function destroy(Request $request, int $tokenId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $deleted = $user->tokens()
            ->where('id', $tokenId)
            ->where('name', 'like', self::NAME_PREFIX.'%')
            ->delete();

        if ($deleted === 0) {
            return response()->json(['message' => 'Токен не найден.'], 404);
        }

        return response()->json(['message' => 'ok']);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatToken(PersonalAccessToken $token): array
    {
        return [
            'id' => $token->id,
            'name' => Str::after($token->name, self::NAME_PREFIX),
            'last_used_at' => $token->last_used_at?->toIso8601String(),
            'expires_at' => $token->expires_at?->toIso8601String(),
            'created_at' => $token->created_at?->toIso8601String(),
        ];
    }
}
