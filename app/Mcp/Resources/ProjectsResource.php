<?php

namespace App\Mcp\Resources;

use App\Models\Project;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\MimeType;
use Laravel\Mcp\Server\Attributes\Uri;
use Laravel\Mcp\Server\Resource;

#[Description('Every project with its ID, name and description. Use an ID in the other composition://project/{projectId}/... resources.')]
#[MimeType('application/json')]
#[Uri('composition://projects')]
class ProjectsResource extends Resource
{
    /**
     * Handle the resource request.
     */
    public function handle(Request $request): Response
    {
        return Response::text(json_encode(Project::query()->orderBy('name')->get()->map(fn (Project $project) => [
            'id' => $project->id,
            'name' => $project->name,
            'description' => $project->description,
            'lifecycle_state' => $project->lifecycle_state->value,
        ])->all(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }
}
