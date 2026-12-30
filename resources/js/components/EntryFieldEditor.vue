<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { tokenLabel } from "../editor/utils";
import type {
  DataGroup,
  EntryFieldOption,
  FieldKind,
  MatrixEntryTypeOption,
} from "../editor/types";

interface MatrixBlock {
  type: string;
  title?: string;
  fields: Record<string, unknown>;
}

const props = defineProps<{
  field: EntryFieldOption;
  value: unknown;
  mapped: boolean;
  twigMode: boolean;
  dataGroups: DataGroup[];
}>();

const emit = defineEmits<{
  update: [value: unknown];
  clear: [];
  toggleTwig: [enabled: boolean];
}>();

const nativeInputKinds = new Set<FieldKind>(["number", "date", "time", "color"]);

const twigToggleKinds = new Set<FieldKind>([
  "lightswitch",
  "select",
  "multiSelect",
  "date",
  "time",
  "color",
  "number",
]);

const matrixBlockType = ref("");

watch(
  () => props.field,
  (field) => {
    matrixBlockType.value = field.entryTypes?.[0]?.handle ?? "";
  },
  { immediate: true },
);

const supportsTwigToggle = computed(
  () => props.field.kind !== undefined && twigToggleKinds.has(props.field.kind),
);

const isTwigMode = computed(() => supportsTwigToggle.value && props.twigMode);

const canInsertDirectToken = computed(() => {
  if (isTwigMode.value) {
    return true;
  }

  const kind = props.field.kind ?? "text";

  return (
    kind === "text" ||
    kind === "multiline" ||
    kind === "richtext" ||
    kind === "relation" ||
    kind === "json"
  );
});

/**
 * Returns a display label for a field's type.
 */
function fieldTypeLabel(field: EntryFieldOption): string {
  return field.type ?? field.kind ?? "Text";
}

/**
 * Reads the current value as a scalar string.
 */
function textValue(): string {
  if (typeof props.value === "string") {
    return props.value;
  }

  if (typeof props.value === "number" || typeof props.value === "boolean") {
    return String(props.value);
  }

  return "";
}

/**
 * Emits a scalar string value or undefined when empty.
 */
function setTextValue(text: string): void {
  emit("update", text === "" ? undefined : text);
}

/**
 * Returns the selected option values of a multi-select field.
 */
function multiValues(): string[] {
  return Array.isArray(props.value) ? props.value.map(String) : [];
}

/**
 * Toggles an option value inside a multi-select field.
 */
function toggleMultiValue(optionValue: string): void {
  const current = multiValues();
  const index = current.indexOf(optionValue);

  if (index === -1) {
    current.push(optionValue);
  } else {
    current.splice(index, 1);
  }

  emit("update", current.length > 0 ? current : undefined);
}

/**
 * Reads a link field's URL or label.
 */
function linkPart(part: "value" | "label"): string {
  if (props.value && typeof props.value === "object" && !Array.isArray(props.value)) {
    const item = (props.value as Record<string, unknown>)[part];

    return typeof item === "string" ? item : "";
  }

  return "";
}

/**
 * Updates a link field's URL or label.
 */
function setLinkPart(part: "value" | "label", text: string): void {
  const next = {
    type: "url",
    value: linkPart("value"),
    label: linkPart("label"),
    [part]: text,
  };

  emit("update", next.value === "" && next.label === "" ? undefined : next);
}

/**
 * Returns the rows of a Table field.
 */
function tableRows(): Record<string, string>[] {
  return Array.isArray(props.value) ? (props.value as Record<string, string>[]) : [];
}

/**
 * Appends an empty row to a Table field.
 */
function addTableRow(): void {
  const row: Record<string, string> = {};

  for (const column of props.field.columns ?? []) {
    row[column.handle] = "";
  }

  emit("update", [...tableRows(), row]);
}

/**
 * Updates a single cell in a Table field.
 */
function setTableCell(rowIndex: number, colHandle: string, text: string): void {
  const rows = tableRows().map((row) => ({ ...row }));

  rows[rowIndex][colHandle] = text;
  emit("update", rows);
}

/**
 * Removes a row from a Table field.
 */
function removeTableRow(rowIndex: number): void {
  const rows = tableRows().filter((_, index) => index !== rowIndex);

  emit("update", rows.length > 0 ? rows : undefined);
}

/**
 * Returns the blocks of a Matrix field.
 */
function matrixBlocks(): MatrixBlock[] {
  return Array.isArray(props.value) ? (props.value as MatrixBlock[]) : [];
}

/**
 * Finds the entry type definition for a Matrix block.
 */
function matrixBlockTypeDef(typeHandle: string): MatrixEntryTypeOption | undefined {
  return (props.field.entryTypes ?? []).find((entryType) => entryType.handle === typeHandle);
}

/**
 * Appends a new block of the selected type to a Matrix field.
 */
function addMatrixBlock(): void {
  const typeHandle = matrixBlockType.value;

  if (!typeHandle) {
    return;
  }

  emit("update", [...matrixBlocks(), { type: typeHandle, fields: {} }]);
}

/**
 * Updates a Matrix block's title.
 */
function setMatrixBlockTitle(blockIndex: number, title: string): void {
  const blocks = matrixBlocks().map((block) => ({
    ...block,
    fields: { ...block.fields },
  }));

  blocks[blockIndex].title = title;
  emit("update", blocks);
}

/**
 * Updates a nested field value inside a Matrix block.
 */
function setMatrixBlockField(blockIndex: number, fieldHandle: string, fieldValue: unknown): void {
  const blocks = matrixBlocks().map((block) => ({
    ...block,
    fields: { ...block.fields },
  }));

  if (fieldValue === "") {
    delete blocks[blockIndex].fields[fieldHandle];
  } else {
    blocks[blockIndex].fields[fieldHandle] = fieldValue;
  }

  emit("update", blocks);
}

/**
 * Removes a block from a Matrix field.
 */
function removeMatrixBlock(blockIndex: number): void {
  const blocks = matrixBlocks().filter((_, index) => index !== blockIndex);

  emit("update", blocks.length > 0 ? blocks : undefined);
}

/**
 * Appends a Twig token to the currently active text-based field.
 */
function insertToken(path: string): void {
  if (!canInsertDirectToken.value) {
    return;
  }

  setTextValue(`${textValue()}${tokenLabel(path)}`);
}
</script>

<template>
  <div class="mapping-editor-head">
    <div>
      <h3>{{ field.name }}</h3>
      <p class="mapping-item-meta">{{ field.handle }} · {{ fieldTypeLabel(field) }}</p>
    </div>
    <div class="mapping-editor-tools">
      <label v-if="supportsTwigToggle" class="choice twig-toggle">
        <input
          type="checkbox"
          :checked="isTwigMode"
          @change="emit('toggleTwig', ($event.target as HTMLInputElement).checked)"
        />
        Use Twig
      </label>
      <craft-button v-if="mapped" type="button" class="clear-mapped-field" @click="emit('clear')">
        Clear
      </craft-button>
    </div>
  </div>

  <div class="mapping-control">
    <template v-if="isTwigMode">
      <textarea
        class="native-input mapping-textarea"
        rows="4"
        spellcheck="false"
        :value="textValue()"
        placeholder="{{ entry_saved.data.entry.title }}"
        @input="setTextValue(($event.target as HTMLTextAreaElement).value)"
      />
    </template>

    <template
      v-else-if="field.kind === 'multiline' || field.kind === 'richtext' || field.kind === 'json'"
    >
      <p v-if="field.kind === 'richtext'" class="hint mapping-hint">
        Supports HTML and Twig templates.
      </p>
      <textarea
        class="native-input mapping-textarea"
        rows="6"
        spellcheck="false"
        :value="textValue()"
        @input="setTextValue(($event.target as HTMLTextAreaElement).value)"
      />
    </template>

    <template v-else-if="field.kind === 'lightswitch'">
      <label class="choice">
        <input
          type="checkbox"
          :checked="value === true"
          @change="emit('update', ($event.target as HTMLInputElement).checked)"
        />
        Enabled
      </label>
    </template>

    <template v-else-if="field.kind === 'select'">
      <select
        class="native mapping-select"
        :value="textValue()"
        @change="setTextValue(($event.target as HTMLSelectElement).value)"
      >
        <option value="">—</option>
        <option v-for="option in field.options ?? []" :key="option.value" :value="option.value">
          {{ option.label }}
        </option>
      </select>
    </template>

    <template v-else-if="field.kind === 'multiSelect'">
      <div class="checklist">
        <label v-for="option in field.options ?? []" :key="option.value" class="choice">
          <input
            type="checkbox"
            :checked="multiValues().includes(option.value)"
            @change="toggleMultiValue(option.value)"
          />
          {{ option.label }}
        </label>
      </div>
    </template>

    <template v-else-if="field.kind === 'relation'">
      <p class="hint mapping-hint">
        Enter comma-separated {{ field.relationType ?? "element" }} IDs or Twig (e.g.
        <code>&#123;&#123; find.data.ids|join(",") &#125;&#125;</code> or <code>12, 34</code>).
      </p>
      <input
        class="native-input mapping-input"
        type="text"
        :value="textValue()"
        placeholder="12, 34"
        @input="setTextValue(($event.target as HTMLInputElement).value)"
      />
    </template>

    <template v-else-if="field.kind === 'link'">
      <label class="mapping-sublabel">
        URL
        <input
          class="native-input mapping-input"
          type="text"
          :value="linkPart('value')"
          placeholder="https://example.com"
          @input="setLinkPart('value', ($event.target as HTMLInputElement).value)"
        />
      </label>
      <label class="mapping-sublabel">
        Label
        <input
          class="native-input mapping-input"
          type="text"
          :value="linkPart('label')"
          placeholder="Read more"
          @input="setLinkPart('label', ($event.target as HTMLInputElement).value)"
        />
      </label>
    </template>

    <template v-else-if="field.kind === 'table'">
      <div v-for="(row, rowIndex) in tableRows()" :key="rowIndex" class="mapping-card">
        <div class="mapping-card-head">
          <span>Row {{ rowIndex + 1 }}</span>
          <button type="button" class="mapping-remove" @click="removeTableRow(rowIndex)">
            Remove
          </button>
        </div>
        <label v-for="column in field.columns ?? []" :key="column.handle" class="mapping-sublabel">
          {{ column.heading }}
          <input
            class="native-input mapping-input"
            type="text"
            :value="row[column.handle] ?? ''"
            @input="
              setTableCell(rowIndex, column.handle, ($event.target as HTMLInputElement).value)
            "
          />
        </label>
      </div>
      <craft-button type="button" class="add-table-row" @click="addTableRow">
        Add row
      </craft-button>
    </template>

    <template v-else-if="field.kind === 'matrix'">
      <div class="matrix-toolbar">
        <select v-model="matrixBlockType" class="native mapping-select">
          <option
            v-for="blockType in field.entryTypes ?? []"
            :key="blockType.handle"
            :value="blockType.handle"
          >
            {{ blockType.name }}
          </option>
        </select>
        <craft-button type="button" class="add-matrix-block" @click="addMatrixBlock">
          Add block
        </craft-button>
      </div>
      <div v-for="(block, blockIndex) in matrixBlocks()" :key="blockIndex" class="mapping-card">
        <div class="mapping-card-head">
          <span>{{ matrixBlockTypeDef(block.type)?.name ?? block.type }}</span>
          <button type="button" class="mapping-remove" @click="removeMatrixBlock(blockIndex)">
            Remove
          </button>
        </div>
        <label v-if="matrixBlockTypeDef(block.type)?.hasTitleField" class="mapping-sublabel">
          Title
          <input
            class="native-input mapping-input"
            type="text"
            :value="block.title ?? ''"
            @input="setMatrixBlockTitle(blockIndex, ($event.target as HTMLInputElement).value)"
          />
        </label>
        <label
          v-for="nested in matrixBlockTypeDef(block.type)?.fields ?? []"
          :key="nested.handle"
          class="mapping-sublabel"
        >
          <span>{{ nested.name }} ({{ fieldTypeLabel(nested) }})</span>
          <input
            v-if="nested.kind === 'lightswitch'"
            type="checkbox"
            :checked="block.fields[nested.handle] === true"
            @change="
              setMatrixBlockField(
                blockIndex,
                nested.handle,
                ($event.target as HTMLInputElement).checked,
              )
            "
          />
          <select
            v-else-if="nested.kind === 'select'"
            class="native mapping-select"
            :value="String(block.fields[nested.handle] ?? '')"
            @change="
              setMatrixBlockField(
                blockIndex,
                nested.handle,
                ($event.target as HTMLSelectElement).value,
              )
            "
          >
            <option value="">—</option>
            <option
              v-for="option in nested.options ?? []"
              :key="option.value"
              :value="option.value"
            >
              {{ option.label }}
            </option>
          </select>
          <textarea
            v-else-if="nested.kind === 'multiline' || nested.kind === 'richtext'"
            class="native-input mapping-textarea"
            rows="3"
            spellcheck="false"
            :value="String(block.fields[nested.handle] ?? '')"
            @input="
              setMatrixBlockField(
                blockIndex,
                nested.handle,
                ($event.target as HTMLTextAreaElement).value,
              )
            "
          />
          <input
            v-else
            class="native-input mapping-input"
            type="text"
            :placeholder="nested.kind === 'relation' ? 'IDs or Twig' : ''"
            :value="String(block.fields[nested.handle] ?? '')"
            @input="
              setMatrixBlockField(
                blockIndex,
                nested.handle,
                ($event.target as HTMLInputElement).value,
              )
            "
          />
        </label>
      </div>
    </template>

    <template v-else>
      <input
        class="native-input mapping-input"
        :type="field.kind && nativeInputKinds.has(field.kind) ? field.kind : 'text'"
        :value="textValue()"
        @input="setTextValue(($event.target as HTMLInputElement).value)"
      />
    </template>
  </div>

  <div class="mapping-data">
    <p class="group">Available data</p>
    <p v-if="!canInsertDirectToken" class="hint mapping-hint">
      Copy or type these Twig variables into any text input above, or enable Use Twig.
    </p>
    <div v-for="group in dataGroups" :key="group.label" class="mapping-data-group">
      <p class="mapping-data-label">{{ group.label }}</p>
      <div class="tokens">
        <button
          v-for="path in group.paths"
          :key="path"
          type="button"
          class="token mapping-token"
          @click="insertToken(path)"
        >
          {{ tokenLabel(path) }}
        </button>
      </div>
      <p v-if="group.hint" class="hint mapping-hint">{{ group.hint }}</p>
    </div>
  </div>
</template>

<style scoped>
.mapping-editor-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 0.75rem;
}

.mapping-editor-head h3 {
  margin: 0;
  font-size: 1rem;
}

.mapping-item-meta {
  margin: 0;
  font-size: 0.75rem;
  color: var(--c-text-quiet);
}

.mapping-editor-tools {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.mapping-control {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.mapping-input,
.mapping-textarea,
.mapping-select {
  width: 100%;
  box-sizing: border-box;
}

.mapping-textarea {
  font-family: ui-monospace, monospace;
  font-size: 0.85rem;
  line-height: 1.5;
  resize: vertical;
}

.mapping-hint {
  margin: 0;
  font-size: 0.8rem;
}

.mapping-sublabel {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  font-size: 0.85rem;
  font-weight: 500;
}

.mapping-card {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  padding: 0.75rem;
  background: var(--c-surface-sunken);
  border-radius: 6px;
}

.mapping-card-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 0.85rem;
  font-weight: 600;
}

.mapping-remove {
  padding: 0;
  font-size: 0.8rem;
  color: var(--c-color-danger-on-quiet);
  background: none;
  border: 0;
  cursor: pointer;
}

.matrix-toolbar {
  display: flex;
  gap: 0.5rem;
  align-items: center;
}

.mapping-data {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  padding-block-start: 0.75rem;
  border-top: 1px solid var(--c-color-border-quiet);
}

.mapping-data .group {
  margin: 0;
  font-size: 0.7rem;
  font-weight: 600;
  color: var(--c-text-quiet);
  text-transform: uppercase;
}

.mapping-data-group {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.mapping-data-label {
  margin: 0;
  font-size: 0.8rem;
  font-weight: 600;
}

.tokens {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
}

.token {
  padding: 0.2rem 0.45rem;
  font-family: ui-monospace, monospace;
  font-size: 0.75rem;
  background: var(--c-surface-sunken);
  border: 0;
  border-radius: 6px;
  cursor: pointer;
}

.checklist {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.choice {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.875rem;
}

.hint {
  color: var(--c-text-quiet);
}

.native-input {
  padding: 0.4rem 0.5rem;
  background-color: var(--c-surface-raised);
  border: 1px solid var(--c-color-neutral-border-normal);
  border-radius: 6px;
}

.native {
  padding: 0.4rem 2rem 0.4rem 0.5rem;
  appearance: none;
  background-color: var(--c-surface-raised);
  border: 1px solid var(--c-color-neutral-border-normal);
  border-radius: 6px;
  background-image:
    linear-gradient(45deg, transparent 50%, currentColor 50%),
    linear-gradient(135deg, currentColor 50%, transparent 50%);
  background-position:
    calc(100% - 1.1rem) center,
    calc(100% - 0.8rem) center;
  background-size: 0.3rem 0.3rem;
  background-repeat: no-repeat;
}
</style>
