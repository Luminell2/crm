<?php

namespace App\Http\Requests;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $task = $this->route('task');

        return $task instanceof Task
            ? $this->user()->can('update', $task)
            : $this->user()->can('create', Task::class);
    }

    public function rules(): array
    {
        $creating = ! $this->route('task');
        $required = $creating ? 'required' : 'sometimes';
        $isBacklog = $this->input('status') === TaskStatus::Backlog->value;

        return [
            'title' => [$required, 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'assignee_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'team_id' => ['nullable', 'integer', 'exists:teams,id', Rule::requiredIf($creating && ! $this->filled('assignee_id'))],
            'priority' => [$required, Rule::enum(TaskPriority::class)],
            'status' => ['sometimes', Rule::enum(TaskStatus::class)],
            'due_at' => $isBacklog
                ? ['nullable', 'date']
                : [$required, 'nullable', 'date', ...($creating ? ['after:now'] : [])],
            'relevant_until' => ['nullable', 'date'],
            'attachments' => ['sometimes', 'array', 'max:20'],
            'attachments.*' => ['file', 'max:'.config('crm.max_upload_kb')],
        ];
    }

    /**
     * Clients send ISO-8601 with an offset (Flutter sends UTC). Eloquent stores
     * the wall-clock time as given, so convert to the app timezone first.
     */
    protected function prepareForValidation(): void
    {
        if (! is_string($this->input('due_at')) || $this->input('due_at') === '') {
            return;
        }

        try {
            $local = Carbon::parse($this->input('due_at'))->setTimezone(config('app.timezone'));
            $this->merge(['due_at' => $local->format('Y-m-d H:i:s')]);
        } catch (InvalidFormatException) {
            // leave as is; the "date" rule reports it
        }
    }

    /** An edit must not leave the task with neither an assignee nor a team. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $task = $this->route('task');
                if (! $task instanceof Task || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $assignee = $this->has('assignee_id') ? $this->input('assignee_id') : $task->assignee_id;
                $team = $this->has('team_id') ? $this->input('team_id') : $task->team_id;

                if (blank($assignee) && blank($team)) {
                    $validator->errors()->add('team_id', 'Укажите ответственного сотрудника или команду для общей задачи.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'team_id.required' => 'Укажите ответственного сотрудника или команду для общей задачи.',
            'due_at.after' => 'Срок выполнения должен быть в будущем.',
        ];
    }
}
