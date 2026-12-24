@php
    use aodihis\craftpipeline\Data\RunFormatting;
    use CraftCms\Cms\Support\Html;
@endphp

<div class="pipe-run-detail">
    <div class="pipe-run-header">
        <div class="pipe-run-status-group">
            <craft-badge fill="{{ $run->status->badgeFill() }}">{{ $run->status->label() }}</craft-badge>
            @if ($run->dryRun)
                <craft-badge fill="gray">Dry run</craft-badge>
            @endif
            @if ($canManage)
                <a href="{{ $pipelineUrl }}" class="pipe-edit-link">Edit {{ $run->pipeline->name ?? 'pipeline' }}</a>
            @endif
        </div>

        @if ($canManage)
            <div class="pipe-run-actions">
                <form method="post" action="{{ $retryUrl }}" class="pipe-inline-form">
                    {!! Html::csrfInput() !!}
                    <input type="hidden" name="mode" value="all">
                    <craft-button
                        type="submit"
                        variant="outline"
                        size="small"
                        @disabled(!$canRetry)
                        @if ($retryDisabledReason !== null) title="{{ $retryDisabledReason }}" @endif
                    >
                        Retry all
                    </craft-button>
                </form>

                @if ($run->status->value === 'failed')
                    <form method="post" action="{{ $retryUrl }}" class="pipe-inline-form">
                        {!! Html::csrfInput() !!}
                        <input type="hidden" name="mode" value="failed">
                        <craft-button
                            type="submit"
                            variant="primary"
                            size="small"
                            @disabled(!$canRetryFromFailed)
                            @if (!$canRetryFromFailed)
                                title="{{ $retryDisabledReason ?? 'Failed step no longer exists in the pipeline.' }}"
                            @endif
                        >
                            Retry from failed step
                        </craft-button>
                    </form>
                @endif
            </div>
        @endif
    </div>

    @if ($run->error)
        <div class="pipe-error-banner" role="alert">
            <strong>Run error:</strong> {{ $run->error }}
        </div>
    @endif

    <dl class="pipe-meta-grid">
        <div class="pipe-meta-item">
            <dt>Pipeline</dt>
            <dd>
                @if ($canManage)
                    <a href="{{ $pipelineUrl }}">{{ $run->pipeline->name ?? '—' }}</a>
                @else
                    {{ $run->pipeline->name ?? '—' }}
                @endif
            </dd>
        </div>
        <div class="pipe-meta-item">
            <dt>Trigger</dt>
            <dd>{{ $run->trigger?->type->label() ?? '—' }}</dd>
        </div>
        <div class="pipe-meta-item">
            <dt>Entry ID</dt>
            <dd>{{ $run->entryId ?? '—' }}</dd>
        </div>
        <div class="pipe-meta-item">
            <dt>Started</dt>
            <dd>{{ $run->startedAt?->format('Y-m-d H:i:s') ?? '—' }}</dd>
        </div>
        <div class="pipe-meta-item">
            <dt>Finished</dt>
            <dd>{{ $run->finishedAt?->format('Y-m-d H:i:s') ?? '—' }}</dd>
        </div>
        <div class="pipe-meta-item">
            <dt>Duration</dt>
            <dd>{{ $durationLabel ?? '—' }}</dd>
        </div>
        @if ($totalTokens > 0)
            <div class="pipe-meta-item">
                <dt>Total tokens</dt>
                <dd>{{ number_format($totalTokens) }}</dd>
            </div>
        @endif
    </dl>

    <section class="pipe-steps-section">
        <h2 class="pipe-section-title">Steps ({{ $run->steps->count() }})</h2>

        @if ($run->steps->isEmpty())
            <craft-empty label="No steps recorded for this run."></craft-empty>
        @else
            <ol class="pipe-steps-list">
                @foreach ($run->steps as $step)
                    @php
                        $stepFill = match ($step->status) {
                            'succeeded' => 'success',
                            'failed' => 'danger',
                            'running' => 'warning',
                            default => 'gray',
                        };
                    @endphp
                    <li class="pipe-step-card @if ($step->status === 'failed') is-failed @endif">
                        <details class="pipe-step-details" @if ($step->status === 'failed') open @endif>
                            <summary class="pipe-step-head">
                                <div class="pipe-step-title">
                                    <span class="pipe-step-chevron" aria-hidden="true"></span>
                                    <span class="pipe-step-index">#{{ $step->position + 1 }}</span>
                                    <code class="pipe-step-handle">{{ $step->handle }}</code>
                                    @if ($step->status)
                                        <craft-badge fill="{{ $stepFill }}">{{ ucfirst($step->status) }}</craft-badge>
                                    @endif
                                </div>

                                <div class="pipe-step-stats">
                                    @if ($step->durationMs !== null)
                                        <span>{{ $step->durationMs }} ms</span>
                                    @endif
                                    @if ($step->tokens !== null)
                                        <span>{{ number_format($step->tokens) }} tokens</span>
                                    @endif
                                </div>
                            </summary>

                            <div class="pipe-step-body">
                                @if ($step->error)
                                    <p class="pipe-step-error">{{ $step->error }}</p>
                                @endif

                                @if ($step->input !== null || $step->output !== null)
                                    <div class="pipe-step-data">
                                        @if ($step->input !== null)
                                            <div class="pipe-data-block">
                                                <div class="pipe-data-label">Input</div>
                                                <pre class="pipe-json">{{ RunFormatting::json($step->input) }}</pre>
                                            </div>
                                        @endif

                                        @if ($step->output !== null)
                                            <div class="pipe-data-block">
                                                <div class="pipe-data-label">Output</div>
                                                <pre class="pipe-json">{{ RunFormatting::json($step->output) }}</pre>
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <p class="pipe-step-empty">No input or output recorded.</p>
                                @endif
                            </div>
                        </details>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
</div>

<style>
.pipe-run-detail {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.pipe-run-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.pipe-run-status-group {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.pipe-edit-link {
    margin-inline-start: 0.5rem;
    font-size: 0.875rem;
}

.pipe-run-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.pipe-inline-form {
    display: inline-flex;
    margin: 0;
}

.pipe-error-banner {
    padding: 0.75rem 1rem;
    border: 1px solid var(--c-color-danger-border, #f3b5b5);
    border-radius: 6px;
    background: var(--c-color-danger-quiet, #fef2f2);
    color: var(--c-color-danger-on-quiet, #b42318);
}

.pipe-meta-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
    gap: 0.75rem;
    margin: 0;
    padding: 0.875rem 1rem;
    background: var(--c-surface-sunken, #f6f8fa);
    border: 1px solid var(--craft-border-color, #d8dee6);
    border-radius: 6px;
}

.pipe-meta-item {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
}

.pipe-meta-item dt {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--c-text-muted, #57606a);
}

.pipe-meta-item dd {
    margin: 0;
    font-size: 0.875rem;
}

.pipe-section-title {
    margin: 0 0 0.75rem;
    font-size: 1rem;
    font-weight: 600;
}

.pipe-steps-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.pipe-step-card {
    background: var(--c-surface-raised, #fff);
    border: 1px solid var(--craft-border-color, #d8dee6);
    border-radius: 6px;
}

.pipe-step-card.is-failed {
    border-color: var(--c-color-danger-border, #f3b5b5);
}

.pipe-step-details {
    margin: 0;
}

.pipe-step-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.875rem 1rem;
    cursor: pointer;
    list-style: none;
}

.pipe-step-head::-webkit-details-marker {
    display: none;
}

.pipe-step-chevron {
    display: inline-block;
    width: 0.45rem;
    height: 0.45rem;
    border-inline-end: 2px solid var(--c-text-muted, #57606a);
    border-block-end: 2px solid var(--c-text-muted, #57606a);
    transform: rotate(-45deg);
    transition: transform 0.12s ease;
}

.pipe-step-details[open] .pipe-step-chevron {
    transform: rotate(45deg);
}

.pipe-step-body {
    display: flex;
    flex-direction: column;
    gap: 0.625rem;
    padding: 0 1rem 0.875rem;
    border-block-start: 1px solid var(--craft-border-color, #e5e7eb);
    padding-block-start: 0.75rem;
}

.pipe-step-empty {
    margin: 0;
    font-size: 0.85rem;
    color: var(--c-text-muted, #57606a);
}

.pipe-step-title {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.pipe-step-index {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--c-text-muted, #57606a);
}

.pipe-step-handle {
    font-weight: 600;
}

.pipe-step-stats {
    display: flex;
    gap: 0.75rem;
    font-size: 0.8rem;
    color: var(--c-text-muted, #57606a);
}

.pipe-step-error {
    margin: 0;
    color: var(--c-color-danger-on-quiet, #b42318);
    font-size: 0.875rem;
}

.pipe-step-data {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr));
    gap: 0.75rem;
}

.pipe-data-block {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
}

.pipe-data-label {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--c-text-muted, #57606a);
}

.pipe-json {
    margin: 0;
    padding: 0.625rem 0.75rem;
    overflow-x: auto;
    font-size: 0.8rem;
    background: var(--c-surface-sunken, #f6f8fa);
    border: 1px solid var(--craft-border-color, #e5e7eb);
    border-radius: 4px;
}
</style>
