<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Events\PipelinePaused;
use aodihis\craftpipeline\Events\RunFailed;
use aodihis\craftpipeline\Mail\PipelineMessage;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Settings;
use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Url;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends optional admin email alerts when pipelines fail or are auto-paused.
 */
#[Singleton]
final class AlertNotifier
{
    public function markJobFailed(int $runId, string $error): void
    {
        $updated = Run::query()
            ->where('id', $runId)
            ->whereIn('status', [RunStatus::Queued->value, RunStatus::Running->value, RunStatus::Waiting->value])
            ->update([
                'status' => RunStatus::Failed->value,
                'error' => $error,
                'finishedAt' => now(),
            ]);

        if ($updated !== 1) {
            return;
        }

        $run = Run::query()->with('pipeline')->find($runId);

        if ($run?->pipeline !== null && !$run->dryRun) {
            event(new RunFailed($run->pipeline, $run, $error));
        }
    }

    public function forRunFailed(RunFailed $event): void
    {
        $settings = Settings::current();

        if (!$settings->notifyOnRunFailure) {
            return;
        }

        $recipients = self::recipients($settings->alertEmails);

        if ($recipients === []) {
            return;
        }

        $url = Url::cpUrl('pipeline/runs/' . $event->run->id);
        $subject = "[Pipeline] Run #{$event->run->id} failed: {$event->pipeline->name}";

        $body = implode("\n\n", [
            "Pipeline \"{$event->pipeline->name}\" failed on run #{$event->run->id}.",
            "Error: {$event->error}",
            "Inspect run: {$url}",
        ]);

        $this->send($recipients, $subject, $body);
    }

    public function forPipelinePaused(PipelinePaused $event): void
    {
        if (!$event->automatic) {
            return;
        }

        $recipients = self::recipients(Settings::current()->alertEmails);

        if ($recipients === []) {
            return;
        }

        $url = Url::cpUrl('pipeline/' . $event->pipeline->id);
        $subject = "[Pipeline] Auto-paused: {$event->pipeline->name}";

        $body = implode("\n\n", [
            "Pipeline \"{$event->pipeline->name}\" was automatically paused.",
            "Reason: {$event->reason}",
            "Review pipeline: {$url}",
        ]);

        $this->send($recipients, $subject, $body);
    }

    /** @return list<string> */
    public static function recipients(?string $raw): array
    {
        $parsed = trim((string) Env::parse($raw));

        if ($parsed === '') {
            return [];
        }

        $emails = [];

        foreach (explode(',', $parsed) as $item) {
            $email = trim($item);

            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $emails[$email] = $email;
            }
        }

        return array_values($emails);
    }

    /** @param list<string> $recipients */
    private function send(array $recipients, string $subject, string $body): void
    {
        $cleanSubject = trim((string) preg_replace('/[\r\n]+/', replacement: ' ', subject: $subject));

        try {
            Mail::to($recipients)->send(new PipelineMessage($cleanSubject, $body, isHtml: false));
        } catch (Throwable $exception) {
            Log::warning('Failed to send pipeline alert email.', [
                'subject' => $cleanSubject,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
