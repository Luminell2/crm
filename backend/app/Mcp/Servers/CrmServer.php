<?php

namespace App\Mcp\Servers;

use App\Mcp\Prompts\DailyBriefingPrompt;
use App\Mcp\Resources\CrmSummaryResource;
use App\Mcp\Tools\AcceptTaskTool;
use App\Mcp\Tools\AddTaskCommentTool;
use App\Mcp\Tools\CreateTaskTool;
use App\Mcp\Tools\DeleteTaskTool;
use App\Mcp\Tools\GetTaskTool;
use App\Mcp\Tools\ListDirectoryTool;
use App\Mcp\Tools\ListNotificationsTool;
use App\Mcp\Tools\ListTasksTool;
use App\Mcp\Tools\ManageTeamTool;
use App\Mcp\Tools\ManageUserTool;
use App\Mcp\Tools\MarkNotificationsReadTool;
use App\Mcp\Tools\UpdateTaskStatusTool;
use App\Mcp\Tools\UpdateTaskTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('CRM Tasks MCP Server')]
#[Version('1.0.0')]
#[Instructions('Manage CRM tasks, comments, notifications, teams, and employees on behalf of the authenticated user. All visibility and role policies (TaskPolicy) are enforced automatically.')]
class CrmServer extends Server
{
    /**
     * @var array<int, class-string<Server\Tool>>
     */
    protected array $tools = [
        ListTasksTool::class,
        GetTaskTool::class,
        CreateTaskTool::class,
        UpdateTaskTool::class,
        DeleteTaskTool::class,
        AcceptTaskTool::class,
        UpdateTaskStatusTool::class,
        AddTaskCommentTool::class,
        ListNotificationsTool::class,
        MarkNotificationsReadTool::class,
        ListDirectoryTool::class,
        ManageTeamTool::class,
        ManageUserTool::class,
    ];

    /**
     * @var array<int, class-string<Server\Resource>>
     */
    protected array $resources = [
        CrmSummaryResource::class,
    ];

    /**
     * @var array<int, class-string<Server\Prompt>>
     */
    protected array $prompts = [
        DailyBriefingPrompt::class,
    ];
}
