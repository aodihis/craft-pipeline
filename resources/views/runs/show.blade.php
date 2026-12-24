@php
    use aodihis\craftpipeline\Data\RunFormatting;
    use CraftCms\Cms\Support\Html;
@endphp

<div class="pline-run-detail">
    <div class="pline-run-header">
        <div class="pline-run-status-group">
            <craft-badge fill="{{ $run->status->badgeFill() }}">{{ $run->status->label() }}</craft-badge>
            @if ($run->dryRun)
                <craft-badge fill="gray">Dry run</craft-badge>
            @endif
            @if ($canManage)
                <a href="{{ $pipelineUrl }}" class="pline-edit-link">Edit {{ $run->pipeline->name ?? 'pipeline' }}</a>
            @endif
        </div>

        @if ($canManage)
            <div class="pline-run-actions">
                <form method="post" action="{{ $retryUrl }}" class="pline-inline-form">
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
                    <form method="post" action="{{ $retryUrl }}" class="pline-inline-form">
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
        <div class="pline-error-banner" role="alert">
            <strong>Run error:</strong> {{ $run->error }}
        </div>
    @endif

    <dl class="pline-meta-grid">
        <div class="pline-meta-item">
            <dt>Pipeline</dt>
            <dd>
                @if ($canManage)
                    <a href="{{ $pipelineUrl }}">{{ $run->pipeline->name ?? '—' }}</a>
                @else
                    {{ $run->pipeline->name ?? '—' }}
                @endif
            </dd>
        </div>
        <div class="pline-meta-item">
            <dt>Trigger</dt>
            <dd>{{ $run->trigger?->type->label() ?? '—' }}</dd>
        </div>
        <div class="pline-meta-item">
            <dt>Entry ID</dt>
            <dd>{{ $run->entryId ?? '—' }}</dd>
        </div>
        <div class="pline-meta-item">
            <dt>Started</dt>
            <dd>{{ $run->startedAt?->format('Y-m-d H:i:s') ?? '—' }}</dd>
        </div>
        <div class="pline-meta-item">
            <dt>Finished</dt>
            <dd>{{ $run->finishedAt?->format('Y-m-d H:i:s') ?? '—' }}</dd>
        </div>
        <div class="pline-meta-item">
            <dt>Duration</dt>
            <dd>{{ $durationLabel ?? '—' }}</dd>
        </div>
        @if ($totalTokens > 0)
            <div class="pline-meta-item">
                <dt>Total tokens</dt>
                <dd>{{ number_format($totalTokens) }}</dd>
            </div>
        @endif
    </dl>

    <section class="pline-steps-section">
        <h2 class="pline-section-title">Steps ({{ $run->steps->count() }})</h2>

        @if ($run->steps->isEmpty())
            <craft-empty label="No steps recorded for this run."></craft-empty>
        @else
            <ol class="pline-steps-list">
                @foreach ($run->steps as $step)
                    @php
                        $stepFill = match ($step->status) {
                            'succeeded' => 'success',
                            'failed' => 'danger',
                            'running' => 'warning',
                            default => 'gray',
                        };
                    @endphp
                    <li class="pline-step-card @if ($step->status === 'failed') is-failed @endif">
                        <details class="pline-step-details" @if ($step->status === 'failed') open @endif>
                            <summary class="pline-step-head">
                                <div class="pline-step-title">
                                    <span class="pline-step-chevron" aria-hidden="true"></span>
                                    <span class="pline-step-index">#{{ $step->position + 1 }}</span>
                                    <code class="pline-step-handle">{{ $step->handle }}</code>
                                    @if ($step->status)
                                        <craft-badge fill="{{ $stepFill }}">{{ ucfirst($step->status) }}</craft-badge>
                                    @endif
                                </div>

                                <div class="pline-step-stats">
                                    @if ($step->durationMs !== null)
                                        <span>{{ $step->durationMs }} ms</span>
                                    @endif
                                    @if ($step->tokens !== null)
                                        <span>{{ number_format($step->tokens) }} tokens</span>
                                    @endif
                                </div>
                            </summary>

                            <div class="pline-step-body">
                                @if ($step->error)
                                    <p class="pline-step-error">{{ $step->error }}</p>
                                @endif

                                @if ($step->input !== null || $step->output !== null)
                                    <div class="pline-step-data">
                                        @if ($step->input !== null)
                                            <div class="pline-data-block">
                                                <div class="pline-data-label">Input</div>
                                                <pre class="pline-json">{{ RunFormatting::json($step->input) }}</pre>
                                            </div>
                                        @endif

                                        @if ($step->output !== null)
                                            <div class="pline-data-block">
                                                <div class="pline-data-label">Output</div>
                                                <pre class="pline-json">{{ RunFormatting::json($step->output) }}</pre>
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <p class="pline-step-empty">No input or output recorded.</p>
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
.pline-run-detail {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.pline-run-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.pline-run-status-group {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.pline-edit-link {
    margin-inline-start: 0.5rem;
    font-size: 0.875rem;
}

.pline-run-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.pline-inline-form {
    display: inline-flex;
    margin: 0;
}

.pline-error-banner {
    padding: 0.75rem 1rem;
    border: 1px solid var(--c-color-danger-border, #f3b5b5);
    border-radius: 6px;
    background: var(--c-color-danger-quiet, #fef2f2);
    color: var(--c-color-danger-on-quiet, #b42318);
}

.pline-meta-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
    gap: 0.75rem;
    margin: 0;
    padding: 0.875rem 1rem;
    background: var(--c-surface-sunken, #f6f8fa);
    border: 1px solid var(--craft-border-color, #d8dee6);
    border-radius: 6px;
}

.pline-meta-item {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
}

.pline-meta-item dt {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--c-text-muted, #57606a);
}

.pline-meta-item dd {
    margin: 0;
    font-size: 0.875rem;
}

.pline-section-title {
    margin: 0 0 0.75rem;
    font-size: 1rem;
    font-weight: 600;
}

.pline-steps-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.pline-step-card {
    background: var(--c-surface-raised, #fff);
    border: 1px solid var(--craft-border-color, #d8dee6);
    border-radius: 6px;
}

.pline-step-card.is-failed {
    border-color: var(--c-color-danger-border, #f3b5b5);
}

.pline-step-details {
    margin: 0;
}

.pline-step-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.875rem 1rem;
    cursor: pointer;
    list-style: none;
}

.pline-step-head::-webkit-details-marker {
    display: none;
}

.pline-step-chevron {
    display: inline-block;
    width: 0.45rem;
    height: 0.45rem;
    border-inline-end: 2px solid var(--c-text-muted, #57606a);
    border-block-end: 2px solid var(--c-text-muted, #57606a);
    transform: rotate(-45deg);
    transition: transform 0.12s ease;
}

.pline-step-details[open] .pline-step-chevron {
    transform: rotate(45deg);
}

.pline-step-body {
    display: flex;
    flex-direction: column;
    gap: 0.625rem;
    padding: 0 1rem 0.875rem;
    border-block-start: 1px solid var(--craft-border-color, #e5e7eb);
    padding-block-start: 0.75rem;
}

.pline-step-empty {
    margin: 0;
    font-size: 0.85rem;
    color: var(--c-text-muted, #57606a);
}

.pline-step-title {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.pline-step-index {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--c-text-muted, #57606a);
}

.pline-step-handle {
    font-weight: 600;
}

.pline-step-stats {
    display: flex;
    gap: 0.75rem;
    font-size: 0.8rem;
    color: var(--c-text-muted, #57606a);
}

.pline-step-error {
    margin: 0;
    color: var(--c-color-danger-on-quiet, #b42318);
    font-size: 0.875rem;
}

.pline-step-data {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr));
    gap: 0.75rem;
}

.pline-data-block {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 0;
}

.pline-data-label {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--c-text-muted, #57606a);
}

.pline-json {
    margin: 0;
    padding: 0.625rem 0.75rem;
    overflow-x: auto;
    font-size: 0.8rem;
    background: var(--c-surface-sunken, #f6f8fa);
    border: 1px solid var(--craft-border-color, #e5e7eb);
    border-radius: 4px;
}
</style>
