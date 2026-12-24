<form method="get" action="{{ $indexUrl }}" class="pline-run-filters">
    @if ($filters['status'] !== null)
        <input type="hidden" name="status" value="{{ $filters['status'] }}">
    @endif
    @if ($filters['search'] !== null)
        <input type="hidden" name="search" value="{{ $filters['search'] }}">
    @endif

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
        <label for="pline-filter-from">From</label>
        <input id="pline-filter-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="pline-input">
    </div>

    <div class="pline-filter-field">
        <label for="pline-filter-to">To</label>
        <input id="pline-filter-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="pline-input">
    </div>

    <div class="pline-filter-actions">
        <craft-button type="submit" variant="primary" size="small">Filter</craft-button>
        @if ($hasFilters)
            <a href="{{ $indexUrl }}" class="pline-reset-link">Reset</a>
        @endif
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
    padding: 0.75rem 1rem;
    background: var(--c-surface-sunken, #f6f8fa);
    border: 1px solid var(--craft-border-color, #d8dee6);
    border-radius: 6px;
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
    height: 2rem;
    padding: 0 0.5rem;
    font-size: 0.875rem;
    background: var(--c-surface-raised, #fff);
    border: 1px solid var(--craft-border-color, #d0d7de);
    border-radius: 4px;
    color: inherit;
}

.pline-filter-actions {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-inline-start: auto;
}

.pline-reset-link {
    font-size: 0.875rem;
    text-decoration: none;
    color: var(--c-text-muted, #57606a);
}

.pline-reset-link:hover {
    text-decoration: underline;
}
</style>
