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

    @if ($progress !== null)
        <div class="pipe-progress-banner" role="status" aria-live="polite">
            <div class="pipe-progress-header">
                <span class="pipe-progress-label">
                    <span class="pipe-progress-dot" aria-hidden="true"></span>
                    {{ $progress['label'] }}
                </span>
                @if ($progress['percent'] !== null)
                    <span class="pipe-progress-percent">{{ $progress['percent'] }}%</span>
                @endif
            </div>
            <div
                class="pipe-progress-track"
                role="progressbar"
                aria-label="Run progress"
                @if ($progress['percent'] !== null)
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="{{ $progress['percent'] }}"
                @endif
            >
                <div
                    class="pipe-progress-fill @if ($progress['percent'] === null) is-indeterminate @endif"
                    @if ($progress['percent'] !== null) style="width: {{ $progress['percent'] }}%" @endif
                ></div>
            </div>
        </div>
    @endif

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
            <dd>{{ $triggerLabel ?? '—' }}</dd>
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
            <craft-empty
                label="{{ $run->status->isInProgress() ? 'Waiting for steps to run…' : 'No steps recorded for this run.' }}"
            ></craft-empty>
        @else
            <ol class="pipe-steps-list">
                @foreach ($run->steps as $step)
                    @php
                        $stepFill = match ($step->status) {
                            'succeeded' => 'success',
                            'failed' => 'danger',
                            'running' => 'warning',
                            'waiting' => 'sky',
                            default => 'gray',
                        };
                    @endphp
                    <li
                        class="pipe-step-card @if ($step->status === 'failed') is-failed @endif"
                        data-step-id="{{ $step->id }}"
                    >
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
