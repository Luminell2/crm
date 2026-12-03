<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommentResource;
use App\Models\Task;
use App\Services\TaskWorkflow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CommentController extends Controller
{
    public function index(Task $task): AnonymousResourceCollection
    {
        $this->authorize('view', $task);

        return CommentResource::collection($task->comments()->with('user')->get());
    }

    public function store(Request $request, Task $task, TaskWorkflow $workflow): CommentResource
    {
        $this->authorize('comment', $task);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        return new CommentResource($workflow->comment($task, $request->user(), $data['body']));
    }
}
