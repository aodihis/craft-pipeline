<script setup lang="ts">
import { computed, ref, watch } from "vue";
import EntryFieldEditor from "./EntryFieldEditor.vue";
import { resolveOptionId } from "../editor/utils";
import type {
  DataGroup,
  EntryFieldOption,
  EntryTypeOption,
  FieldChoice,
  FieldKind,
  MatrixEntryTypeOption,
  Option,
  SectionOption,
  TableColumnOption,
} from "../editor/types";

export type {
  DataGroup,
  EntryFieldOption,
  EntryTypeOption,
  FieldChoice,
  FieldKind,
  MatrixEntryTypeOption,
  Option,
  SectionOption,
  TableColumnOption,
};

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
const twigHandles = ref<Record<string, boolean>>({});

const draftEntryId = ref("");
const draftSectionId = ref<number | null>(null);
const draftEntryTypeId = ref<number | null>(null);
const draftAuthorId = ref<number | null>(null);
const draftPublish = ref(false);
const draftEnabled = ref<"keep" | "enabled" | "disabled">("enabled");
const draftTitle = ref("");
const draftFields = ref<Record<string, unknown>>({});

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
    draftSectionId.value = resolveOptionId(selectableSections.value, props.settings.section);
    draftEntryTypeId.value = resolveOptionId(availableEntryTypes.value, props.settings.entryType);
    draftAuthorId.value = resolveOptionId(props.authors, props.settings.authorId);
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
  },
  { immediate: true },
);

watch(tab, () => {
  authorOpen.value = false;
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
}

/**
 * Returns a display label for a field's type.
 */
function fieldTypeLabel(field: EntryFieldOption): string {
  return field.type ?? field.kind ?? "Text";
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
 * Updates or deletes a custom field value in the draft.
 */
function updateFieldValue(handle: string, value: unknown): void {
  if (value === undefined) {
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
            <EntryFieldEditor
              v-if="activeField"
              :field="activeField"
              :value="draftFields[activeField.handle]"
              :mapped="isMapped(activeField.handle)"
              :twig-mode="Boolean(twigHandles[activeField.handle])"
              :data-groups="dataGroups"
              @update="updateFieldValue(activeField.handle, $event)"
              @clear="clearField(activeField.handle)"
              @toggle-twig="toggleTwigMode(activeField.handle, $event)"
            />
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

.is-missing {
  border-color: var(--c-color-warning-fill-loud);
}

.modal-footer {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
}
</style>
