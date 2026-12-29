<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Services\PipelinePortability;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Imports a pipeline from an uploaded JSON file or JSON payload.
 */
final class ImportPipelineController
{
    public function __invoke(Request $request, PipelinePortability $portability): Response
    {
        $validated = $request->validate([
            'file' => ['nullable', 'file', 'max:512'],
            'json' => ['nullable', 'string', 'max:524288'],
        ]);

        $file = $validated['file'] ?? null;
        $raw = $file instanceof UploadedFile ? $file->getContent() : (string) ($validated['json'] ?? '');

        if (trim($raw) === '') {
            return $this->failure($request, 'Choose a pipeline JSON file to import.');
        }

        try {
            $imported = $portability->fromJson($raw);
        } catch (InvalidArgumentException $exception) {
            return $this->failure($request, $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return new JsonResponse(['id' => $imported->id, 'name' => $imported->name], status: 201);
        }

        Flash::success('Pipeline “' . $imported->name . '” imported (disabled).');

        return redirect(Url::cpUrl('pipeline/' . $imported->id));
    }

    private function failure(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse(['error' => $message], status: 422);
        }

        Flash::error($message);

        return redirect(Url::cpUrl('pipeline'));
    }
}
