<?php

namespace App\Mcp\Resources;

use App\Models\Project;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\MimeType;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;
use Laravel\Mcp\Server\Resource;
use Laravel\Mcp\Support\UriTemplate;

#[Description('Project identity and musical properties such as tempo, meter, mode and length, with counts of sections, motifs and constraints.')]
#[MimeType('application/json')]
class SummaryResource extends Resource implements HasUriTemplate
{
    public function uriTemplate(): UriTemplate
    {
        return new UriTemplate('composition://project/{projectId}/summary');
    }

    /**
     * Handle the resource request.
     */
    public function handle(Request $request): Response
    {
        $project = Project::query()
            ->withCount(['sections', 'motifs', 'constraints'])
            ->where('id', $request->get('projectId'))
            ->first();

        if ($project === null) {
            return Response::error('Project not found.');
        }

        return Response::text(json_encode([
            'id' => $project->id,
            'name' => $project->name,
            'description' => $project->description,
            'properties' => $project->properties,
            'lifecycle_state' => $project->lifecycle_state->value,
            'counts' => [
                'sections' => $project->sections_count,
                'motifs' => $project->motifs_count,
                'constraints' => $project->constraints_count,
            ],
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }
}
