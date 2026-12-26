<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Data\LoopStructure;
use aodihis\craftpipeline\Data\NodeDefinition;
use aodihis\craftpipeline\Data\PipelineDefinition;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Services\TriggerConflictGuard;
use Closure;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Validates and saves a new or existing pipeline.
 */
final class SavePipelineController
{
    public function __construct(
        private readonly Steps $steps,
        private readonly TriggerConflictGuard $conflicts,
    ) {}

    public function __invoke(Request $request, Pipelines $pipelines, ?int $id = null): RedirectResponse
    {
        $pipeline = $id !== null ? $pipelines->find($id) : null;

        if ($id !== null && $pipeline === null) {
            abort(404);
        }

        $notReserved = static function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && in_array(strtolower($value), NodeDefinition::RESERVED_HANDLES, strict: true)) {
                $fail("The {$attribute} handle is reserved.");
            }
        };

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'enabled' => ['boolean'],
            'triggers' => ['required', 'array', 'min:1'],
            'triggers.*.id' => ['nullable', 'integer'],
            'triggers.*.handle' => [
                'nullable',
                'string',
                'regex:' . Pipelines::HANDLE_PATTERN,
                'distinct',
                $notReserved,
            ],
            'triggers.*.type' => ['required', 'string', Rule::enum(TriggerType::class)],
            'triggers.*.settings' => ['nullable', 'array'],
            'steps' => [
                'present',
                'array',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (!is_array($value)) {
                        return;
                    }

                    $error = LoopStructure::validate(array_values($value));

                    if ($error !== null) {
                        $fail($error);
                    }
                },
            ],
            'steps.*.handle' => ['required', 'string', 'regex:' . Pipelines::HANDLE_PATTERN, 'distinct', $notReserved],
            'steps.*.type' => ['required', 'string', Rule::in($this->steps->types())],
            'steps.*.settings' => ['nullable', 'array'],
        ]);

        try {
            $definition = PipelineDefinition::fromArray($validated);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['steps' => [$exception->getMessage()]]);
        }

        $conflict = $this->conflicts->findConflict($definition, $pipeline?->id);

        if ($conflict !== null) {
            throw ValidationException::withMessages([$conflict['key'] => [$conflict['message']]]);
        }

        $saved = $pipelines->save($pipeline, $validated);

        return redirect(Url::cpUrl('pipeline/' . $saved->id));
    }
}
