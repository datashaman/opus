<?php

use App\Enums\ConstraintScope;
use App\Enums\TransformationType;
use App\Models\GraphConstraint;
use App\Models\Motif;
use App\Models\Project;
use App\Models\ProvenanceRecord;
use App\Models\Section;

function writeCompositionDocument(array $overrides = []): string
{
    $document = array_replace([
        'source' => 'test importer',
        'project' => [
            'name' => 'Study',
            'description' => 'A two-section study.',
            'properties' => ['tempo' => 54, 'meter' => [4, 4]],
        ],
        'sections' => [
            ['key' => 'a', 'name' => 'Statement', 'narrative_role' => 'introduction', 'start_bar' => 1, 'end_bar' => 4, 'properties' => ['chords' => [0, 1]]],
            ['key' => 'b', 'name' => 'Lift', 'narrative_role' => 'escalation', 'start_bar' => 5, 'end_bar' => 8],
        ],
        'motifs' => [[
            'name' => 'Theme',
            'type' => 'theme',
            'content' => ['notes' => [[4, 6], [2, 2]]],
            'appearances' => [
                ['section' => 'a', 'start_bar' => 1, 'end_bar' => 4, 'transformations' => []],
                ['section' => 'b', 'start_bar' => 5, 'end_bar' => 8, 'transformations' => [
                    ['type' => 'transposition', 'parameters' => ['degrees' => 2], 'description' => 'Second half lifted'],
                ]],
            ],
        ]],
        'constraints' => [
            ['name' => 'Mode', 'scope' => 'global', 'parameters' => ['mode' => 'dark']],
            ['name' => 'Tonic close', 'scope' => 'section', 'section' => 'b'],
        ],
    ], $overrides);

    $path = tempnam(sys_get_temp_dir(), 'composition').'.json';
    file_put_contents($path, json_encode($document));

    return $path;
}

test('import creates the project graph with provenance', function () {
    $this->artisan('composition:import', ['path' => writeCompositionDocument()])
        ->expectsOutputToContain('2 sections, 1 motifs, 2 appearances, 1 transformations, 2 constraints.')
        ->assertSuccessful();

    $project = Project::query()->sole();
    expect($project->name)->toBe('Study')
        ->and($project->properties)->toBe(['tempo' => 54, 'meter' => [4, 4]]);

    $sections = $project->sections()->orderBy('position')->get();
    expect($sections->pluck('name')->all())->toBe(['Statement', 'Lift'])
        ->and($sections->first()->properties)->toBe(['chords' => [0, 1]]);

    $motif = Motif::query()->sole();
    expect($motif->content)->toBe(['notes' => [[4, 6], [2, 2]]]);

    $lift = $motif->appearances()->where('start_bar', 5)->sole();
    expect($lift->section_id)->toBe($sections->last()->id)
        ->and($lift->transformations()->sole()->type)->toBe(TransformationType::Transposition);

    $sectionConstraint = GraphConstraint::query()->where('scope', ConstraintScope::Section)->sole();
    expect($sectionConstraint->constrainable)->toBeInstanceOf(Section::class)
        ->and($sectionConstraint->constrainable->is($sections->last()))->toBeTrue();

    expect(ProvenanceRecord::query()->count())->toBe(8)
        ->and(ProvenanceRecord::query()->distinct()->pluck('source_name')->all())->toBe(['test importer']);
});

test('import rejects references to unknown sections without writing anything', function () {
    $path = writeCompositionDocument([
        'constraints' => [['name' => 'Tonic close', 'scope' => 'section', 'section' => 'missing']],
    ]);

    $this->artisan('composition:import', ['path' => $path])
        ->expectsOutputToContain('Unknown section key: missing.')
        ->assertFailed();

    expect(Project::query()->count())->toBe(0);
});

test('import rejects unknown enum values', function () {
    $path = writeCompositionDocument([
        'sections' => [['key' => 'a', 'name' => 'Statement', 'narrative_role' => 'chorus', 'start_bar' => 1, 'end_bar' => 4]],
        'motifs' => [],
        'constraints' => [],
    ]);

    $this->artisan('composition:import', ['path' => $path])->assertFailed();

    expect(Project::query()->count())->toBe(0);
});
