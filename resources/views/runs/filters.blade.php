<form method="get" action="{{ $indexUrl }}" class="pline-run-filters">
    <div class="pline-filter-field">
        <label for="pline-filter-pipeline">Pipeline</label>
        <select id="pline-filter-pipeline" name="pipeline" class="pline-select">
            <option value="">All pipelines</option>
            @foreach ($pipelines as $pipeline)
                <option value="{{ $pipeline->id }}" @selected($filters['pipeline'] === $pipeline->id)>
                    {{ $pipeline->name }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="pline-filter-field">
        <label for="pline-filter-status">Status</label>
        <select id="pline-filter-status" name="status" class="pline-select">
            <option value="">All statuses</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>
                    {{ $status->label() }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="pline-filter-field">
        <label for="pline-filter-from">From</label>
        <input id="pline-filter-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="pline-input">
    </div>

    <div class="pline-filter-field">
        <label for="pline-filter-to">To</label>
        <input id="pline-filter-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="pline-input">
    </div>

    <div class="pline-filter-actions">
        @if ($hasFilters)
            <a href="{{ $indexUrl }}" class="pline-btn pline-btn--secondary">Reset</a>
        @endif
        <button type="submit" class="pline-btn pline-btn--primary">Apply filters</button>
    </div>
</form>

<style>
.cp-content-view--constrained:has(.pline-run-filters) {
    max-width: none;
    width: 100%;
    margin-inline: 0;
}

.cp-container:has(.pline-run-filters) {
    grid-template-columns: 1.5rem minmax(0, 1fr) 1.5rem;
}

.pline-run-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 0.75rem;
    padding: 0.875rem 1rem;
    background: var(--c-surface-sunken, #f6f8fa);
    border: 1px solid var(--craft-border-color, #d8dee6);
    border-radius: 8px;
}

.pline-filter-field {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    min-width: 10rem;
}

.pline-filter-field label {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--c-text-muted, #57606a);
}

.pline-select,
.pline-input {
    height: 2.25rem;
    padding: 0 0.625rem;
    font-size: 0.875rem;
    background: var(--c-surface-raised, #fff);
    border: 1px solid var(--craft-border-color, #d0d7de);
    border-radius: 6px;
    color: inherit;
}

.pline-filter-actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-inline-start: auto;
}

.pline-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 2.25rem;
    padding: 0 1rem;
    font-size: 0.875rem;
    font-weight: 600;
    border-radius: 6px;
    border: 1px solid transparent;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
}

.pline-btn--primary {
    background: var(--c-accent, #2563eb);
    color: #fff;
}

.pline-btn--primary:hover {
    filter: brightness(0.95);
}

.pline-btn--secondary {
    background: var(--c-surface-raised, #fff);
    border-color: var(--craft-border-color, #d0d7de);
    color: inherit;
}

.pline-btn--secondary:hover {
    background: var(--c-surface-hover, #f3f4f6);
}
</style>
