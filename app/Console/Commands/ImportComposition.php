<?php

namespace App\Console\Commands;

use App\Enums\ConstraintScope;
use App\Enums\LifecycleState;
use App\Enums\MotifType;
use App\Enums\NarrativeRole;
use App\Enums\ProvenanceAction;
use App\Enums\ProvenanceSource;
use App\Enums\TransformationType;
use App\Models\GraphConstraint;
use App\Models\Motif;
use App\Models\MotifAppearance;
use App\Models\Project;
use App\Models\Section;
use App\Models\Transformation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use JsonException;

#[Signature('composition:import {path : JSON document describing a project, its sections, motifs and constraints} {--source= : Name recorded in provenance; defaults to the document\'s source}')]
#[Description('Create a project from a JSON composition document')]
class ImportComposition extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $path = (string) $this->argument('path');

        if (! is_file($path)) {
            $this->error("No file at {$path}.");

            return self::FAILURE;
        }

        try {
            $document = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->error("Invalid JSON: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $validator = Validator::make(is_array($document) ? $document : [], $this->rules());

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $data = $validator->validated();
        $sectionKeys = array_column($data['sections'], 'key');

        foreach ($this->referencedSectionKeys($data) as $key) {
            if (! in_array($key, $sectionKeys, true)) {
                $this->error("Unknown section key: {$key}.");

                return self::FAILURE;
            }
        }

        $sourceName = $this->option('source') ?? $data['source'] ?? 'import';
        $reason = 'Imported from '.basename($path);

        $project = DB::transaction(fn (): Project => $this->import($data, $sourceName, $reason));

        $this->info("Imported {$project->name} as project {$project->id}.");
        $this->line(sprintf(
            '%d sections, %d motifs, %d appearances, %d transformations, %d constraints.',
            $project->sections()->count(),
            $project->motifs()->count(),
            MotifAppearance::query()->whereIn('motif_id', $project->motifs()->select('id'))->count(),
            Transformation::query()->whereHas('motifAppearance.motif', fn ($query) => $query->where('project_id', $project->id))->count(),
            $project->constraints()->count(),
        ));

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'source' => ['nullable', 'string', 'max:255'],
            'project' => ['required', 'array'],
            'project.name' => ['required', 'string', 'max:255'],
            'project.description' => ['nullable', 'string'],
            'project.properties' => ['nullable', 'array'],

            'sections' => ['required', 'array', 'min:1'],
            'sections.*.key' => ['required', 'string', 'distinct'],
            'sections.*.parent' => ['nullable', 'string'],
            'sections.*.name' => ['required', 'string', 'max:255'],
            'sections.*.narrative_role' => ['nullable', Rule::enum(NarrativeRole::class)],
            'sections.*.start_bar' => ['required', 'integer', 'min:1'],
            'sections.*.end_bar' => ['required', 'integer', 'gte:sections.*.start_bar'],
            'sections.*.properties' => ['nullable', 'array'],

            'motifs' => ['present', 'array'],
            'motifs.*.name' => ['required', 'string', 'max:255'],
            'motifs.*.type' => ['required', Rule::enum(MotifType::class)],
            'motifs.*.description' => ['nullable', 'string'],
            'motifs.*.content' => ['nullable', 'array'],
            'motifs.*.appearances' => ['present', 'array'],
            'motifs.*.appearances.*.section' => ['required', 'string'],
            'motifs.*.appearances.*.start_bar' => ['required', 'integer', 'min:1'],
            'motifs.*.appearances.*.end_bar' => ['required', 'integer', 'gte:motifs.*.appearances.*.start_bar'],
            'motifs.*.appearances.*.description' => ['nullable', 'string'],
            'motifs.*.appearances.*.transformations' => ['present', 'array'],
            'motifs.*.appearances.*.transformations.*.type' => ['required', Rule::enum(TransformationType::class)],
            'motifs.*.appearances.*.transformations.*.parameters' => ['nullable', 'array'],
            'motifs.*.appearances.*.transformations.*.description' => ['nullable', 'string'],

            'constraints' => ['present', 'array'],
            'constraints.*.name' => ['required', 'string', 'max:255'],
            'constraints.*.scope' => ['required', Rule::in([ConstraintScope::Global->value, ConstraintScope::Section->value])],
            'constraints.*.section' => ['required_if:constraints.*.scope,section', 'nullable', 'string'],
            'constraints.*.description' => ['nullable', 'string'],
            'constraints.*.parameters' => ['nullable', 'array'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function referencedSectionKeys(array $data): array
    {
        $keys = array_column($data['sections'], 'parent');

        foreach ($data['motifs'] as $motif) {
            array_push($keys, ...array_column($motif['appearances'], 'section'));
        }

        array_push($keys, ...array_column($data['constraints'], 'section'));

        return array_values(array_unique(array_filter($keys, is_string(...))));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function import(array $data, string $sourceName, string $reason): Project
    {
        $project = Project::query()->create([
            'name' => $data['project']['name'],
            'description' => $data['project']['description'] ?? null,
            'properties' => $data['project']['properties'] ?? null,
            'lifecycle_state' => LifecycleState::Active,
        ]);

        /** @var array<string, Section> $sections */
        $sections = [];

        foreach ($data['sections'] as $position => $section) {
            $sections[$section['key']] = $this->record($project->sections()->create([
                'name' => $section['name'],
                'narrative_role' => $section['narrative_role'] ?? null,
                'start_bar' => $section['start_bar'],
                'end_bar' => $section['end_bar'],
                'position' => $position,
                'properties' => $section['properties'] ?? null,
                'lifecycle_state' => LifecycleState::Active,
            ]), $sourceName, $reason);
        }

        foreach ($data['sections'] as $section) {
            if (isset($section['parent'])) {
                $sections[$section['key']]->update(['parent_section_id' => $sections[$section['parent']]->id]);
            }
        }

        foreach ($data['motifs'] as $motifData) {
            /** @var Motif $motif */
            $motif = $this->record($project->motifs()->create([
                'name' => $motifData['name'],
                'type' => $motifData['type'],
                'description' => $motifData['description'] ?? null,
                'content' => $motifData['content'] ?? null,
                'lifecycle_state' => LifecycleState::Active,
            ]), $sourceName, $reason);

            foreach ($motifData['appearances'] as $appearanceData) {
                /** @var MotifAppearance $appearance */
                $appearance = $this->record($motif->appearances()->create([
                    'section_id' => $sections[$appearanceData['section']]->id,
                    'start_bar' => $appearanceData['start_bar'],
                    'end_bar' => $appearanceData['end_bar'],
                    'description' => $appearanceData['description'] ?? null,
                    'lifecycle_state' => LifecycleState::Active,
                ]), $sourceName, $reason);

                foreach ($appearanceData['transformations'] as $transformation) {
                    $this->record($appearance->transformations()->create([
                        'type' => $transformation['type'],
                        'parameters' => $transformation['parameters'] ?? null,
                        'description' => $transformation['description'] ?? null,
                        'lifecycle_state' => LifecycleState::Active,
                    ]), $sourceName, $reason);
                }
            }
        }

        foreach ($data['constraints'] as $constraintData) {
            $constraint = new GraphConstraint([
                'scope' => $constraintData['scope'],
                'name' => $constraintData['name'],
                'description' => $constraintData['description'] ?? null,
                'parameters' => $constraintData['parameters'] ?? null,
                'lifecycle_state' => LifecycleState::Active,
            ]);
            $constraint->project()->associate($project);

            if (isset($constraintData['section'])) {
                $constraint->constrainable()->associate($sections[$constraintData['section']]);
            }

            $constraint->save();
            $this->record($constraint, $sourceName, $reason);
        }

        return $project;
    }

    /**
     * @template TModel of Section|Motif|MotifAppearance|Transformation|GraphConstraint
     *
     * @param  TModel  $model
     * @return TModel
     */
    private function record(Model $model, string $sourceName, string $reason): Model
    {
        $model->provenanceRecords()->create([
            'action' => ProvenanceAction::Created,
            'source' => ProvenanceSource::System,
            'source_name' => $sourceName,
            'reason' => $reason,
        ]);

        return $model;
    }
}
