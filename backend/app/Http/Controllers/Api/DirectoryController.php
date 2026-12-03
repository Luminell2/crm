<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeamResource;
use App\Http\Resources\UserResource;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** People and teams to pick from when a manager creates a task in the app. */
class DirectoryController extends Controller
{
    public function users(Request $request): AnonymousResourceCollection
    {
        $this->authorize('create', Task::class);

        return UserResource::collection(User::query()->where('is_active', true)->orderBy('name')->get());
    }

    public function teams(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $teams = $user->canManageTasks() ? Team::query()->orderBy('name')->get() : $user->teams()->orderBy('name')->get();

        return TeamResource::collection($teams);
    }
}
