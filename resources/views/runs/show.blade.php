<pipe-run-poller
    url="{{ $statusUrl }}"
    etag="{{ $etag }}"
    interval="2000"
    @if ($run->status->isInProgress()) active @endif
>
    {!! $detailHtml !!}
</pipe-run-poller>

<style>
pipe-run-poller {
    display: block;
}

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

.pipe-progress-banner {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 0.75rem 1rem;
    background: var(--c-surface-sunken, #f6f8fa);
    border: 1px solid var(--craft-border-color, #d8dee6);
    border-radius: 6px;
}

.pipe-progress-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    font-size: 0.875rem;
}

.pipe-progress-label {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    font-weight: 500;
}

.pipe-progress-dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 9999px;
    background: var(--c-accent, #2563eb);
    animation: pipe-pulse 1.5s ease-in-out infinite;
}

.pipe-progress-percent {
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--c-text-muted, #57606a);
}

.pipe-progress-track {
    position: relative;
    height: 0.375rem;
    overflow: hidden;
    background: var(--craft-border-color, #d8dee6);
    border-radius: 9999px;
}

.pipe-progress-fill {
    height: 100%;
    background: var(--c-accent, #2563eb);
    border-radius: 9999px;
    transition: width 0.25s ease;
}

.pipe-progress-fill.is-indeterminate {
    position: absolute;
    width: 35%;
    animation: pipe-indeterminate 1.4s ease-in-out infinite;
}

@keyframes pipe-pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.35; }
}

@keyframes pipe-indeterminate {
    0% { inset-inline-start: -35%; }
    100% { inset-inline-start: 100%; }
}

@media (prefers-reduced-motion: reduce) {
    .pipe-progress-dot,
    .pipe-progress-fill.is-indeterminate {
        animation: none;
    }

    .pipe-progress-fill.is-indeterminate {
        width: 100%;
        opacity: 0.5;
    }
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
