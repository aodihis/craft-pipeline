@php
    use CraftCms\Cms\Support\Html;
@endphp

<details class="pipe-import">
    <summary class="pipe-import-toggle">Import pipeline JSON</summary>
    <form method="post" action="{{ $importUrl }}" enctype="multipart/form-data" class="pipe-import-form">
        {!! Html::csrfInput() !!}
        <input type="file" name="file" accept=".json,application/json" required class="pipe-import-file">
        <craft-button type="submit" variant="outline" size="small">Import</craft-button>
    </form>
</details>

<style>
.pipe-import {
    margin-block-start: 1rem;
    padding: 0.75rem 1rem;
    background: var(--c-surface-sunken, #f6f8fa);
    border: 1px solid var(--craft-border-color, #d8dee6);
    border-radius: 6px;
}

.pipe-import-toggle {
    cursor: pointer;
    font-size: 0.875rem;
    font-weight: 600;
}

.pipe-import-form {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
    margin-block-start: 0.75rem;
}

.pipe-import-file {
    font-size: 0.875rem;
}
</style>
