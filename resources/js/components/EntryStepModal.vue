<script setup lang="ts">
import { computed, ref, watch } from "vue";

export interface Option {
  id: number;
  name: string;
  handle: string;
}

export interface SectionOption extends Option {
  type?: "single" | "channel" | "structure";
  entryTypeIds?: number[];
}

export type FieldKind =
  | "text"
  | "multiline"
  | "richtext"
  | "number"
  | "lightswitch"
  | "date"
  | "time"
  | "color"
  | "select"
  | "multiSelect"
  | "relation"
  | "link"
  | "table"
  | "matrix"
  | "json";

export interface FieldChoice {
  label: string;
  value: string;
}

export interface TableColumnOption {
  handle: string;
  heading: string;
}

export interface MatrixEntryTypeOption {
  handle: string;
  name: string;
  hasTitleField: boolean;
  fields: EntryFieldOption[];
}

export interface EntryFieldOption {
  handle: string;
  name: string;
  type?: string;
  kind?: FieldKind;
  options?: FieldChoice[];
  columns?: TableColumnOption[];
  entryTypes?: MatrixEntryTypeOption[];
  relationType?: "assets" | "entries" | "users";
}

export interface EntryTypeOption extends Option {
  hasTitleField?: boolean;
  fields?: EntryFieldOption[];
}

export interface DataGroup {
  label: string;
  hint?: string;
  paths: string[];
}

interface MatrixBlock {
  type: string;
  title?: string;
  fields: Record<string, unknown>;
}

const props = defineProps<{
  open: boolean;
  stepType: "createEntry" | "updateEntry";
  settings: Record<string, unknown>;
  sections: SectionOption[];
  entryTypes: EntryTypeOption[];
  authors: Option[];
  dataGroups: DataGroup[];
}>();

const emit = defineEmits<{
  close: [];
  apply: [settings: Record<string, unknown>];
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

const tab = ref<"setup" | "fields">("setup");
const sectionSearch = ref("");
const entryTypeSearch = ref("");
const authorSearch = ref("");
const authorOpen = ref(false);
const fieldSearch = ref("");
const activeHandle = ref<string | null>(null);
const matrixBlockType = ref("");
const twigHandles = ref<Record<string, boolean>>({});

const draftEntryId = ref("");
const draftSectionId = ref<number | null>(null);
const draftEntryTypeId = ref<number | null>(null);
const draftAuthorId = ref<number | null>(null);
const draftPublish = ref(false);
const draftEnabled = ref<"keep" | "enabled" | "disabled">("enabled");
const draftTitle = ref("");
const draftFields = ref<Record<string, unknown>>({});

/**
 * Resolves an option ID from a stored numeric ID or string handle.
 */
function resolveId<T extends Option>(options: T[], value: unknown): number | null {
  if (value === null || value === undefined || value === "") {
    return null;
  }

  const numeric = typeof value === "number" ? value : Number(value);

  if (Number.isInteger(numeric) && numeric > 0) {
    return options.find((option) => option.id === numeric)?.id ?? null;
  }

  return typeof value === "string"
    ? (options.find((option) => option.handle === value)?.id ?? null)
    : null;
}

const selectableSections = computed(() =>
  props.stepType === "createEntry"
    ? props.sections.filter((section) => section.type !== "single")
    : props.sections,
);

const selectedSection = computed(
  () => selectableSections.value.find((section) => section.id === draftSectionId.value) ?? null,
);

const availableEntryTypes = computed(() => {
  if (!selectedSection.value) {
    return [];
  }

  const allowedIds = new Set(selectedSection.value.entryTypeIds ?? []);

  return props.entryTypes.filter((entryType) => allowedIds.has(entryType.id));
});

const selectedEntryType = computed(
  () => availableEntryTypes.value.find((type) => type.id === draftEntryTypeId.value) ?? null,
);

const customFields = computed(() => selectedEntryType.value?.fields ?? []);

const canMapFields = computed(() => selectedEntryType.value !== null);

const filteredSections = computed(() => {
  const query = sectionSearch.value.trim().toLowerCase();

  return query === ""
    ? selectableSections.value
    : selectableSections.value.filter((section) => section.name.toLowerCase().includes(query));
});

const filteredEntryTypes = computed(() => {
  const query = entryTypeSearch.value.trim().toLowerCase();

  return query === ""
    ? availableEntryTypes.value
    : availableEntryTypes.value.filter((type) => type.name.toLowerCase().includes(query));
});

const filteredAuthors = computed(() => {
  const query = authorSearch.value.trim().toLowerCase();

  return query === ""
    ? props.authors
    : props.authors.filter((author) => author.name.toLowerCase().includes(query));
});

const selectedAuthorName = computed(
  () => props.authors.find((author) => author.id === draftAuthorId.value)?.name ?? "None",
);

const filteredFields = computed(() => {
  const query = fieldSearch.value.trim().toLowerCase();

  return query === ""
    ? customFields.value
    : customFields.value.filter(
        (field) =>
          field.name.toLowerCase().includes(query) || field.handle.toLowerCase().includes(query),
      );
});

const activeField = computed(
  () => customFields.value.find((field) => field.handle === activeHandle.value) ?? null,
);

const mappedCount = computed(
  () => customFields.value.filter((field) => isMapped(field.handle)).length,
);

const supportsTwigToggle = computed(() =>
  Boolean(activeField.value?.kind && twigToggleKinds.has(activeField.value.kind)),
);

const isTwigMode = computed(() =>
  activeField.value ? Boolean(twigHandles.value[activeField.value.handle]) : false,
);

const canInsertDirectToken = computed(() => {
  if (!activeField.value) {
    return false;
  }

  const kind = activeField.value.kind ?? "text";

  return (
    isTwigMode.value ||
    kind === "text" ||
    kind === "multiline" ||
    kind === "richtext" ||
    kind === "relation" ||
    kind === "json"
  );
});

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) {
      return;
    }

    tab.value = "setup";
    sectionSearch.value = "";
    entryTypeSearch.value = "";
    authorSearch.value = "";
    authorOpen.value = false;
    fieldSearch.value = "";
    draftEntryId.value =
      typeof props.settings.entry === "string" || typeof props.settings.entry === "number"
        ? String(props.settings.entry)
        : "";
    draftSectionId.value = resolveId(selectableSections.value, props.settings.section);
    draftEntryTypeId.value = resolveId(availableEntryTypes.value, props.settings.entryType);
    draftAuthorId.value = resolveId(props.authors, props.settings.authorId);
    draftPublish.value = props.settings.publish === true;

    if (props.settings.enabled === true) {
      draftEnabled.value = "enabled";
    } else if (props.settings.enabled === false) {
      draftEnabled.value = "disabled";
    } else {
      draftEnabled.value = props.stepType === "createEntry" ? "enabled" : "keep";
    }

    draftTitle.value = typeof props.settings.title === "string" ? props.settings.title : "";

    const rawFields = props.settings.fields;

    draftFields.value =
      rawFields && typeof rawFields === "object" && !Array.isArray(rawFields)
        ? (JSON.parse(JSON.stringify(rawFields)) as Record<string, unknown>)
        : {};

    initTwigHandles();
    activeHandle.value = customFields.value[0]?.handle ?? null;
    syncMatrixType();
  },
  { immediate: true },
);

watch(tab, () => {
  authorOpen.value = false;
});

watch(activeHandle, () => {
  syncMatrixType();
});

/**
 * Marks structured fields that already contain Twig syntax to open in Twig mode.
 */
function initTwigHandles(): void {
  twigHandles.value = {};

  for (const field of customFields.value) {
    const value = draftFields.value[field.handle];

    if (
      field.kind &&
      twigToggleKinds.has(field.kind) &&
      typeof value === "string" &&
      (value.includes("{{") || value.includes("{%"))
    ) {
      twigHandles.value[field.handle] = true;
    }
  }
}

/**
 * Selects an author ID (or null for none) and closes the author dropdown.
 */
function selectAuthor(id: number | null): void {
  draftAuthorId.value = id;
  authorOpen.value = false;
  authorSearch.value = "";
}

/**
 * Selects a section and clears incompatible entry type and field mappings.
 */
function selectSection(id: number): void {
  if (draftSectionId.value === id) {
    return;
  }

  draftSectionId.value = id;

  if (!availableEntryTypes.value.some((type) => type.id === draftEntryTypeId.value)) {
    draftEntryTypeId.value = null;
    draftFields.value = {};
    activeHandle.value = null;
  }
}

/**
 * Selects an entry type and prunes mapped fields not present on it.
 */
function selectEntryType(id: number): void {
  draftEntryTypeId.value = id;

  const valid = new Set(customFields.value.map((field) => field.handle));
  const next: Record<string, unknown> = {};

  for (const [handle, value] of Object.entries(draftFields.value)) {
    if (valid.has(handle)) {
      next[handle] = value;
    }
  }

  draftFields.value = next;
  initTwigHandles();
  activeHandle.value = customFields.value[0]?.handle ?? null;
  syncMatrixType();
}

/**
 * Returns a display label for a field's type.
 */
function fieldTypeLabel(field: EntryFieldOption): string {
  return field.type ?? field.kind ?? "Text";
}

/**
 * Sets the default block type selector when viewing a Matrix field.
 */
function syncMatrixType(): void {
  matrixBlockType.value = activeField.value?.entryTypes?.[0]?.handle ?? "";
}

/**
 * Returns whether a field currently has a non-empty mapped value in the draft.
 */
function isMapped(handle: string): boolean {
  const value = draftFields.value[handle];

  if (value === undefined || value === null || value === "") {
    return false;
  }

  if (Array.isArray(value)) {
    return value.length > 0;
  }

  if (typeof value === "object") {
    return Object.values(value).some((item) => item !== "" && item !== null && item !== undefined);
  }

  return true;
}

/**
 * Reads a scalar string value from the draft for a field.
 */
function textValue(handle: string): string {
  const value = draftFields.value[handle];

  if (typeof value === "string") {
    return value;
  }

  if (typeof value === "number" || typeof value === "boolean") {
    return String(value);
  }

  return "";
}

/**
 * Sets a scalar string value on the draft, removing the key when empty.
 */
function setTextValue(handle: string, value: string): void {
  if (value === "") {
    delete draftFields.value[handle];
  } else {
    draftFields.value[handle] = value;
  }
}

/**
 * Clears the mapped value of a field.
 */
function clearField(handle: string): void {
  delete draftFields.value[handle];
  twigHandles.value[handle] = false;
}

/**
 * Toggles Twig mode for a structured field.
 */
function toggleTwigMode(handle: string, enabled: boolean): void {
  twigHandles.value[handle] = enabled;
  const current = draftFields.value[handle];

  if (enabled && typeof current !== "string") {
    draftFields.value[handle] = "";
  } else if (!enabled && typeof current === "string") {
    const field = customFields.value.find((item) => item.handle === handle);
    const hasTwig = current.includes("{{") || current.includes("{%");

    const nonStringKind =
      field?.kind === "lightswitch" ||
      field?.kind === "multiSelect" ||
      field?.kind === "link" ||
      field?.kind === "table" ||
      field?.kind === "matrix";

    if (hasTwig || nonStringKind) {
      delete draftFields.value[handle];
    }
  }
}

/**
 * Returns the selected option values of a multi-select field.
 */
function multiValues(handle: string): string[] {
  const value = draftFields.value[handle];

  return Array.isArray(value) ? value.map(String) : [];
}

/**
 * Toggles an option value inside a multi-select field.
 */
function toggleMultiValue(handle: string, optionValue: string): void {
  const current = multiValues(handle);
  const index = current.indexOf(optionValue);

  if (index === -1) {
    current.push(optionValue);
  } else {
    current.splice(index, 1);
  }

  if (current.length > 0) {
    draftFields.value[handle] = current;
  } else {
    delete draftFields.value[handle];
  }
}

/**
 * Reads a link field's URL or label.
 */
function linkPart(handle: string, part: "value" | "label"): string {
  const current = draftFields.value[handle];

  if (current && typeof current === "object" && !Array.isArray(current)) {
    const item = (current as Record<string, unknown>)[part];

    return typeof item === "string" ? item : "";
  }

  return "";
}

/**
 * Updates a link field's URL or label.
 */
function setLinkPart(handle: string, part: "value" | "label", text: string): void {
  const next = {
    type: "url",
    value: linkPart(handle, "value"),
    label: linkPart(handle, "label"),
    [part]: text,
  };

  if (next.value === "" && next.label === "") {
    delete draftFields.value[handle];
  } else {
    draftFields.value[handle] = next;
  }
}

/**
 * Returns the rows of a Table field.
 */
function tableRows(handle: string): Record<string, string>[] {
  const value = draftFields.value[handle];

  return Array.isArray(value) ? (value as Record<string, string>[]) : [];
}

/**
 * Appends an empty row to a Table field.
 */
function addTableRow(field: EntryFieldOption): void {
  const row: Record<string, string> = {};

  for (const column of field.columns ?? []) {
    row[column.handle] = "";
  }

  draftFields.value[field.handle] = [...tableRows(field.handle), row];
}

/**
 * Updates a single cell in a Table field.
 */
function setTableCell(handle: string, rowIndex: number, colHandle: string, value: string): void {
  const rows = tableRows(handle).map((row) => ({ ...row }));

  rows[rowIndex][colHandle] = value;
  draftFields.value[handle] = rows;
}

/**
 * Removes a row from a Table field.
 */
function removeTableRow(handle: string, rowIndex: number): void {
  const rows = tableRows(handle).filter((_, index) => index !== rowIndex);

  if (rows.length > 0) {
    draftFields.value[handle] = rows;
  } else {
    delete draftFields.value[handle];
  }
}

/**
 * Returns the blocks of a Matrix field.
 */
function matrixBlocks(handle: string): MatrixBlock[] {
  const value = draftFields.value[handle];

  return Array.isArray(value) ? (value as MatrixBlock[]) : [];
}

/**
 * Finds the entry type definition for a Matrix block.
 */
function matrixBlockTypeDef(
  field: EntryFieldOption,
  typeHandle: string,
): MatrixEntryTypeOption | undefined {
  return (field.entryTypes ?? []).find((entryType) => entryType.handle === typeHandle);
}

/**
 * Appends a new block of the selected type to a Matrix field.
 */
function addMatrixBlock(field: EntryFieldOption): void {
  const typeHandle = matrixBlockType.value;

  if (!typeHandle) {
    return;
  }

  draftFields.value[field.handle] = [
    ...matrixBlocks(field.handle),
    { type: typeHandle, fields: {} },
  ];
}

/**
 * Updates a Matrix block's title.
 */
function setMatrixBlockTitle(handle: string, blockIndex: number, title: string): void {
  const blocks = matrixBlocks(handle).map((block) => ({
    ...block,
    fields: { ...block.fields },
  }));

  blocks[blockIndex].title = title;
  draftFields.value[handle] = blocks;
}

/**
 * Updates a nested field value inside a Matrix block.
 */
function setMatrixBlockField(
  handle: string,
  blockIndex: number,
  fieldHandle: string,
  value: unknown,
): void {
  const blocks = matrixBlocks(handle).map((block) => ({
    ...block,
    fields: { ...block.fields },
  }));

  if (value === "") {
    delete blocks[blockIndex].fields[fieldHandle];
  } else {
    blocks[blockIndex].fields[fieldHandle] = value;
  }

  draftFields.value[handle] = blocks;
}

/**
 * Removes a block from a Matrix field.
 */
function removeMatrixBlock(handle: string, blockIndex: number): void {
  const blocks = matrixBlocks(handle).filter((_, index) => index !== blockIndex);

  if (blocks.length > 0) {
    draftFields.value[handle] = blocks;
  } else {
    delete draftFields.value[handle];
  }
}

/**
 * Formats a variable path as a Twig template token.
 */
function tokenLabel(path: string): string {
  return `{{ ${path} }}`;
}

/**
 * Appends a Twig token to the currently active text-based field.
 */
function insertToken(path: string): void {
  if (!activeField.value || !canInsertDirectToken.value) {
    return;
  }

  setTextValue(
    activeField.value.handle,
    `${textValue(activeField.value.handle)}${tokenLabel(path)}`,
  );
}

/**
 * Commits the modal's draft settings back to the step.
 */
function apply(): void {
  const next: Record<string, unknown> = {};

  if (props.stepType === "updateEntry" && draftEntryId.value.trim() !== "") {
    next.entry = draftEntryId.value;
  }

  if (draftSectionId.value !== null) {
    next.section = draftSectionId.value;
  }

  if (draftEntryTypeId.value !== null) {
    next.entryType = draftEntryTypeId.value;
  }

  if (props.stepType === "createEntry" && draftAuthorId.value !== null) {
    next.authorId = draftAuthorId.value;
  }

  if (draftPublish.value) {
    next.publish = true;
  }

  if (draftEnabled.value === "enabled" && props.stepType === "updateEntry") {
    next.enabled = true;
  } else if (draftEnabled.value === "disabled") {
    next.enabled = false;
  }

  if (selectedEntryType.value?.hasTitleField !== false && draftTitle.value.trim() !== "") {
    next.title = draftTitle.value;
  }

  const cleanedFields: Record<string, unknown> = {};

  for (const field of customFields.value) {
    if (isMapped(field.handle)) {
      cleanedFields[field.handle] = draftFields.value[field.handle];
    }
  }

  if (Object.keys(cleanedFields).length > 0) {
    next.fields = cleanedFields;
  }

  emit("apply", next);
}
</script>

<template>
  <craft-dialog
    class="entry-step-modal"
    :open.prop="open"
    :label="stepType === 'createEntry' ? 'Configure Create entry' : 'Configure Update entry'"
    close-on-outside-click
    @craft-hide="emit('close')"
  >
    <div v-if="open" class="entry-modal-body">
      <div class="modal-tabs" role="tablist">
        <button
          type="button"
          role="tab"
          class="modal-tab tab-setup"
          :aria-selected="tab === 'setup'"
          :class="{ active: tab === 'setup' }"
          @click="tab = 'setup'"
        >
          Setup
        </button>
        <button
          type="button"
          role="tab"
          class="modal-tab tab-fields"
          :aria-selected="tab === 'fields'"
          :class="{ active: tab === 'fields' }"
          :disabled="!canMapFields"
          @click="tab = 'fields'"
        >
          Fields
          <craft-badge v-if="mappedCount > 0">{{ mappedCount }}</craft-badge>
        </button>
      </div>

      <div v-if="tab === 'setup'" class="setup-grid">
        <div class="setup-col">
          <div v-if="stepType === 'updateEntry'" class="setup-group">
            <label class="mapping-sublabel">
              Entry ID *
              <input
                v-model="draftEntryId"
                class="native-input mapping-input entry-id-input"
                :class="{ 'is-missing': draftEntryId.trim() === '' }"
                type="text"
                required
                placeholder="{{ entry_saved.data.entry.id }}"
              />
            </label>
            <p class="hint mapping-hint">
              Required. Enter an entry ID or Twig expression like
              <code>&#123;&#123; entry_saved.data.entry.id &#125;&#125;</code>.
            </p>
          </div>

          <div class="setup-group">
            <p class="setup-label">Section</p>
            <input
              v-model="sectionSearch"
              class="native-input mapping-search section-search"
              type="search"
              placeholder="Search sections"
              aria-label="Search sections"
            />
            <div
              class="picker-list"
              :class="{ 'is-missing': stepType === 'createEntry' && draftSectionId === null }"
            >
              <label
                v-for="section in filteredSections"
                :key="section.id"
                class="choice picker-row"
              >
                <input
                  type="radio"
                  name="entry-step-section"
                  :checked="draftSectionId === section.id"
                  @change="selectSection(section.id)"
                />
                {{ section.name }}
              </label>
              <p v-if="filteredSections.length === 0" class="hint mapping-hint">
                No sections match.
              </p>
            </div>
          </div>

          <div class="setup-group">
            <p class="setup-label">Entry type</p>
            <template v-if="selectedSection">
              <input
                v-model="entryTypeSearch"
                class="native-input mapping-search entry-type-search"
                type="search"
                placeholder="Search entry types"
                aria-label="Search entry types"
              />
              <div
                class="picker-list"
                :class="{ 'is-missing': stepType === 'createEntry' && draftEntryTypeId === null }"
              >
                <label
                  v-for="entryType in filteredEntryTypes"
                  :key="entryType.id"
                  class="choice picker-row"
                >
                  <input
                    type="radio"
                    name="entry-step-type"
                    :checked="draftEntryTypeId === entryType.id"
                    @change="selectEntryType(entryType.id)"
                  />
                  {{ entryType.name }}
                </label>
                <p v-if="filteredEntryTypes.length === 0" class="hint mapping-hint">
                  No entry types match.
                </p>
              </div>
            </template>
            <p v-else class="hint mapping-hint">Select a section first to choose an entry type.</p>
          </div>
        </div>

        <div class="setup-col">
          <div v-if="stepType === 'createEntry'" class="setup-group author-dropdown">
            <p class="setup-label">Author (optional)</p>
            <button
              type="button"
              class="native mapping-select dropdown-trigger author-trigger"
              :aria-expanded="authorOpen"
              @click="authorOpen = !authorOpen"
            >
              {{ selectedAuthorName }}
            </button>
            <div v-if="authorOpen" class="dropdown-panel" @keydown.esc.stop="authorOpen = false">
              <input
                v-model="authorSearch"
                class="native-input mapping-search author-search"
                type="search"
                placeholder="Search authors"
                aria-label="Search authors"
              />
              <div class="dropdown-options">
                <button
                  type="button"
                  class="dropdown-option"
                  :class="{ selected: draftAuthorId === null }"
                  @click="selectAuthor(null)"
                >
                  None
                </button>
                <button
                  v-for="author in filteredAuthors"
                  :key="author.id"
                  type="button"
                  class="dropdown-option"
                  :class="{ selected: draftAuthorId === author.id }"
                  @click="selectAuthor(author.id)"
                >
                  {{ author.name }}
                </button>
                <p v-if="filteredAuthors.length === 0" class="hint mapping-hint">
                  No authors match.
                </p>
              </div>
            </div>
          </div>

          <div class="setup-group">
            <label class="mapping-sublabel">
              Save as
              <select
                class="native mapping-select entry-save-mode"
                :value="draftPublish ? 'live' : 'draft'"
                @change="draftPublish = ($event.target as HTMLSelectElement).value === 'live'"
              >
                <option value="draft">Draft</option>
                <option value="live">Live</option>
              </select>
            </label>
          </div>

          <div class="setup-group">
            <label class="mapping-sublabel">
              Status
              <select v-model="draftEnabled" class="native mapping-select entry-status-mode">
                <option v-if="stepType === 'updateEntry'" value="keep">Keep current</option>
                <option value="enabled">Enabled</option>
                <option value="disabled">Disabled</option>
              </select>
            </label>
          </div>

          <div v-if="!canMapFields" class="setup-group">
            <p class="hint mapping-hint">
              Select a section and entry type to unlock the Fields tab.
            </p>
          </div>
          <div v-else class="setup-group">
            <craft-button type="button" class="goto-fields" @click="tab = 'fields'">
              Continue to Fields →
            </craft-button>
          </div>
        </div>
      </div>

      <div v-else class="fields-tab">
        <div v-if="selectedEntryType?.hasTitleField !== false" class="title-row">
          <label class="mapping-sublabel">
            Title{{ stepType === "createEntry" ? " *" : "" }}
            <input
              v-model="draftTitle"
              class="native-input mapping-input entry-title-input"
              :class="{ 'is-missing': stepType === 'createEntry' && draftTitle.trim() === '' }"
              type="text"
              placeholder="{{ entry_saved.data.entry.title }}"
            />
          </label>
          <p class="hint mapping-hint">
            Supports Twig, e.g. <code>&#123;&#123; entry_saved.data.entry.title &#125;&#125;</code>.
          </p>
        </div>

        <div class="mapping-layout">
          <div class="mapping-sidebar">
            <input
              v-model="fieldSearch"
              class="native-input mapping-search"
              type="search"
              placeholder="Search fields"
              aria-label="Search fields"
            />
            <div class="mapping-list">
              <button
                v-for="field in filteredFields"
                :key="field.handle"
                type="button"
                class="mapping-item"
                :class="{ active: activeHandle === field.handle }"
                @click="activeHandle = field.handle"
              >
                <span class="mapping-item-text">
                  <span class="mapping-item-name">{{ field.name }}</span>
                  <span class="mapping-item-meta">
                    {{ field.handle }} · {{ fieldTypeLabel(field) }}
                  </span>
                </span>
                <span v-if="isMapped(field.handle)" class="mapped-dot" title="Mapped" />
              </button>
              <p v-if="filteredFields.length === 0" class="hint">No fields match.</p>
            </div>
          </div>

          <div class="mapping-editor">
            <template v-if="activeField">
              <div class="mapping-editor-head">
                <div>
                  <h3>{{ activeField.name }}</h3>
                  <p class="mapping-item-meta">
                    {{ activeField.handle }} · {{ fieldTypeLabel(activeField) }}
                  </p>
                </div>
                <div class="mapping-editor-tools">
                  <label v-if="supportsTwigToggle" class="choice twig-toggle">
                    <input
                      type="checkbox"
                      :checked="isTwigMode"
                      @change="
                        toggleTwigMode(
                          activeField.handle,
                          ($event.target as HTMLInputElement).checked,
                        )
                      "
                    />
                    Use Twig
                  </label>
                  <craft-button
                    v-if="isMapped(activeField.handle)"
                    type="button"
                    class="clear-mapped-field"
                    @click="clearField(activeField.handle)"
                  >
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
                    :value="textValue(activeField.handle)"
                    placeholder="{{ entry_saved.data.entry.title }}"
                    @input="
                      setTextValue(activeField.handle, ($event.target as HTMLTextAreaElement).value)
                    "
                  />
                </template>

                <template
                  v-else-if="
                    activeField.kind === 'multiline' ||
                    activeField.kind === 'richtext' ||
                    activeField.kind === 'json'
                  "
                >
                  <p v-if="activeField.kind === 'richtext'" class="hint mapping-hint">
                    Supports HTML and Twig templates.
                  </p>
                  <textarea
                    class="native-input mapping-textarea"
                    rows="6"
                    spellcheck="false"
                    :value="textValue(activeField.handle)"
                    @input="
                      setTextValue(activeField.handle, ($event.target as HTMLTextAreaElement).value)
                    "
                  />
                </template>

                <template v-else-if="activeField.kind === 'lightswitch'">
                  <label class="choice">
                    <input
                      type="checkbox"
                      :checked="draftFields[activeField.handle] === true"
                      @change="
                        draftFields[activeField.handle] = (
                          $event.target as HTMLInputElement
                        ).checked
                      "
                    />
                    Enabled
                  </label>
                </template>

                <template v-else-if="activeField.kind === 'select'">
                  <select
                    class="native mapping-select"
                    :value="textValue(activeField.handle)"
                    @change="
                      setTextValue(activeField.handle, ($event.target as HTMLSelectElement).value)
                    "
                  >
                    <option value="">—</option>
                    <option
                      v-for="option in activeField.options ?? []"
                      :key="option.value"
                      :value="option.value"
                    >
                      {{ option.label }}
                    </option>
                  </select>
                </template>

                <template v-else-if="activeField.kind === 'multiSelect'">
                  <div class="checklist">
                    <label
                      v-for="option in activeField.options ?? []"
                      :key="option.value"
                      class="choice"
                    >
                      <input
                        type="checkbox"
                        :checked="multiValues(activeField.handle).includes(option.value)"
                        @change="toggleMultiValue(activeField.handle, option.value)"
                      />
                      {{ option.label }}
                    </label>
                  </div>
                </template>

                <template v-else-if="activeField.kind === 'relation'">
                  <p class="hint mapping-hint">
                    Enter comma-separated {{ activeField.relationType ?? "element" }} IDs or Twig
                    (e.g. <code>&#123;&#123; find.data.ids|join(",") &#125;&#125;</code> or
                    <code>12, 34</code>).
                  </p>
                  <input
                    class="native-input mapping-input"
                    type="text"
                    :value="textValue(activeField.handle)"
                    placeholder="12, 34"
                    @input="
                      setTextValue(activeField.handle, ($event.target as HTMLInputElement).value)
                    "
                  />
                </template>

                <template v-else-if="activeField.kind === 'link'">
                  <label class="mapping-sublabel">
                    URL
                    <input
                      class="native-input mapping-input"
                      type="text"
                      :value="linkPart(activeField.handle, 'value')"
                      placeholder="https://example.com"
                      @input="
                        setLinkPart(
                          activeField.handle,
                          'value',
                          ($event.target as HTMLInputElement).value,
                        )
                      "
                    />
                  </label>
                  <label class="mapping-sublabel">
                    Label
                    <input
                      class="native-input mapping-input"
                      type="text"
                      :value="linkPart(activeField.handle, 'label')"
                      placeholder="Read more"
                      @input="
                        setLinkPart(
                          activeField.handle,
                          'label',
                          ($event.target as HTMLInputElement).value,
                        )
                      "
                    />
                  </label>
                </template>

                <template v-else-if="activeField.kind === 'table'">
                  <div
                    v-for="(row, rowIndex) in tableRows(activeField.handle)"
                    :key="rowIndex"
                    class="mapping-card"
                  >
                    <div class="mapping-card-head">
                      <span>Row {{ rowIndex + 1 }}</span>
                      <button
                        type="button"
                        class="mapping-remove"
                        @click="removeTableRow(activeField.handle, rowIndex)"
                      >
                        Remove
                      </button>
                    </div>
                    <label
                      v-for="column in activeField.columns ?? []"
                      :key="column.handle"
                      class="mapping-sublabel"
                    >
                      {{ column.heading }}
                      <input
                        class="native-input mapping-input"
                        type="text"
                        :value="row[column.handle] ?? ''"
                        @input="
                          setTableCell(
                            activeField.handle,
                            rowIndex,
                            column.handle,
                            ($event.target as HTMLInputElement).value,
                          )
                        "
                      />
                    </label>
                  </div>
                  <craft-button
                    type="button"
                    class="add-table-row"
                    @click="addTableRow(activeField)"
                  >
                    Add row
                  </craft-button>
                </template>

                <template v-else-if="activeField.kind === 'matrix'">
                  <div class="matrix-toolbar">
                    <select v-model="matrixBlockType" class="native mapping-select">
                      <option
                        v-for="blockType in activeField.entryTypes ?? []"
                        :key="blockType.handle"
                        :value="blockType.handle"
                      >
                        {{ blockType.name }}
                      </option>
                    </select>
                    <craft-button
                      type="button"
                      class="add-matrix-block"
                      @click="addMatrixBlock(activeField)"
                    >
                      Add block
                    </craft-button>
                  </div>
                  <div
                    v-for="(block, blockIndex) in matrixBlocks(activeField.handle)"
                    :key="blockIndex"
                    class="mapping-card"
                  >
                    <div class="mapping-card-head">
                      <span>
                        {{ matrixBlockTypeDef(activeField, block.type)?.name ?? block.type }}
                      </span>
                      <button
                        type="button"
                        class="mapping-remove"
                        @click="removeMatrixBlock(activeField.handle, blockIndex)"
                      >
                        Remove
                      </button>
                    </div>
                    <label
                      v-if="matrixBlockTypeDef(activeField, block.type)?.hasTitleField"
                      class="mapping-sublabel"
                    >
                      Title
                      <input
                        class="native-input mapping-input"
                        type="text"
                        :value="block.title ?? ''"
                        @input="
                          setMatrixBlockTitle(
                            activeField.handle,
                            blockIndex,
                            ($event.target as HTMLInputElement).value,
                          )
                        "
                      />
                    </label>
                    <label
                      v-for="nested in matrixBlockTypeDef(activeField, block.type)?.fields ?? []"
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
                            activeField.handle,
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
                            activeField.handle,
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
                            activeField.handle,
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
                            activeField.handle,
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
                    :type="
                      activeField.kind && nativeInputKinds.has(activeField.kind)
                        ? activeField.kind
                        : 'text'
                    "
                    :value="textValue(activeField.handle)"
                    @input="
                      setTextValue(activeField.handle, ($event.target as HTMLInputElement).value)
                    "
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
            <p v-else class="hint">This entry type has no custom fields.</p>
          </div>
        </div>
      </div>
    </div>

    <div slot="footer" class="modal-footer">
      <craft-button type="button" class="entry-modal-cancel" @click="emit('close')">
        Cancel
      </craft-button>
      <craft-button type="button" variant="primary" class="entry-modal-apply" @click="apply">
        Done
      </craft-button>
    </div>
  </craft-dialog>
</template>

<style scoped>
.entry-step-modal {
  --c-dialog-inline-size: min(94vw, 60rem);
  --c-dialog-max-inline-size: min(94vw, 60rem);
}

.entry-modal-body {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.modal-tabs {
  display: flex;
  gap: 0.25rem;
  border-bottom: 1px solid var(--c-color-border-quiet);
}

.modal-tab {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.5rem 0.9rem;
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--c-text-quiet);
  background: none;
  border: 0;
  border-bottom: 2px solid transparent;
  cursor: pointer;
}

.modal-tab.active {
  color: var(--c-text-normal);
  border-bottom-color: var(--c-color-accent-border-loud);
}

.modal-tab:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.setup-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 1.5rem;
}

.setup-col {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  min-width: 0;
}

.setup-group {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}

.setup-label {
  margin: 0;
  font-size: 0.85rem;
  font-weight: 600;
}

.picker-list {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  max-height: 8.25rem;
  overflow-y: auto;
  padding: 0.4rem;
  border: 1px solid var(--c-color-border-quiet);
  border-radius: 6px;
}

.picker-row {
  padding: 0.2rem 0.3rem;
  line-height: 1.4;
}

.author-dropdown {
  position: relative;
}

.dropdown-trigger {
  text-align: start;
  cursor: pointer;
}

.dropdown-panel {
  position: absolute;
  top: 100%;
  left: 0;
  right: 0;
  z-index: 3;
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  margin-top: 0.25rem;
  padding: 0.45rem;
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: 6px;
  box-shadow: var(--c-shadow-lg);
}

.dropdown-options {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  max-height: 8.25rem;
  overflow-y: auto;
}

.dropdown-option {
  padding: 0.35rem 0.5rem;
  font-size: 0.85rem;
  text-align: start;
  background: none;
  border: 0;
  border-radius: 4px;
  cursor: pointer;
}

.dropdown-option:hover,
.dropdown-option.selected {
  background: var(--c-surface-sunken);
}

.fields-tab {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.title-row {
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
  padding-block-end: 0.75rem;
  border-bottom: 1px solid var(--c-color-border-quiet);
}

.mapping-layout {
  display: grid;
  grid-template-columns: 16rem 1fr;
  gap: 1rem;
  min-height: 22rem;
}

.mapping-sidebar {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  border-inline-end: 1px solid var(--c-color-border-quiet);
  padding-inline-end: 1rem;
}

.mapping-search,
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

.mapping-list {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  max-height: 22rem;
  overflow-y: auto;
}

.mapping-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.5rem 0.6rem;
  text-align: start;
  background: none;
  border: 1px solid transparent;
  border-radius: 6px;
  cursor: pointer;
}

.mapping-item:hover {
  background: var(--c-surface-sunken);
}

.mapping-item.active {
  background: var(--c-surface-sunken);
  border-color: var(--c-color-accent-border-loud);
}

.mapping-item-text {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.mapping-item-name {
  font-weight: 600;
  font-size: 0.875rem;
}

.mapping-item-meta {
  margin: 0;
  font-size: 0.75rem;
  color: var(--c-text-quiet);
}

.mapped-dot {
  flex: none;
  width: 0.5rem;
  height: 0.5rem;
  border-radius: 50%;
  background: var(--c-color-success-fill-loud);
}

.mapping-editor {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  min-width: 0;
}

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

.is-missing {
  border-color: var(--c-color-warning-fill-loud);
}

.modal-footer {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
}
</style>
