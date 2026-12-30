<?php

namespace App\Mcp\Servers;

use App\Mcp\Resources\ConstraintsResource;
use App\Mcp\Resources\MotifsResource;
use App\Mcp\Resources\ProjectsResource;
use App\Mcp\Resources\ProvenanceResource;
use App\Mcp\Resources\SectionsResource;
use App\Mcp\Resources\SummaryResource;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Composition Server')]
#[Version('0.1.0')]
#[Instructions('Read-only access to the Opus MCP composition graph. Start with composition://projects to find a project ID, then read its summary, sections, motifs, appearances, transformations, constraints, and provenance.')]
class CompositionServer extends Server
{
    protected array $tools = [
        //
    ];

    /**
     * @var array<int, class-string<Server\Resource>>
     */
    protected array $resources = [
        ProjectsResource::class,
        SummaryResource::class,
        SectionsResource::class,
        MotifsResource::class,
        ConstraintsResource::class,
        ProvenanceResource::class,
    ];

    protected array $prompts = [
        //
    ];
}
