<script setup lang="ts">
import { computed, ref, watch } from "vue";
import type {
  DataGroup,
  EntryFieldOption,
  EntryTypeOption,
  Option,
  SectionOption,
} from "./EntryStepModal.vue";

interface FieldFilterRow {
  handle: string;
  value: string;
}

const props = defineProps<{
  open: boolean;
  settings: Record<string, unknown>;
  sections: SectionOption[];
  entryTypes: EntryTypeOption[];
  sites: Option[];
  authors: Option[];
  dataGroups: DataGroup[];
}>();

const emit = defineEmits<{
  close: [];
  apply: [settings: Record<string, unknown>];
}>();

const builtInKeys = [
  "search",
  "title",
  "slug",
  "authorId",
  "relatedTo",
  "postDate",
  "expiryDate",
  "orderBy",
];

const tab = ref<"scope" | "filters">("scope");
const filterMode = ref<"builder" | "twig">("builder");
const sectionSearch = ref("");
const entryTypeSearch = ref("");
const authorSearch = ref("");
const authorOpen = ref(false);

const draftLimit = ref("");

const isLimitMissing = computed(() => {
  const parsed = Number(String(draftLimit.value).trim());

  return !Number.isInteger(parsed) || parsed <= 0;
});

const draftStatus = ref("");
const draftSiteId = ref<number | null>(null);
const draftSectionIds = ref<number[]>([]);
const draftEntryTypeIds = ref<number[]>([]);
const draftBuiltIn = ref<Record<string, string>>({});
const draftFieldFilters = ref<FieldFilterRow[]>([]);
const draftCriteriaTwig = ref("");
const nextFieldHandle = ref("");

/**
 * Resolves a stored ID or handle list into numeric option IDs.
 */
function resolveIds<T extends Option>(options: T[], plural: unknown, singular: unknown): number[] {
  let raw: unknown[] = [];

  if (Array.isArray(plural) && plural.length > 0) {
    raw = plural;
  } else if (singular) {
    raw = [singular];
  }

  const ids: number[] = [];

  for (const item of raw) {
    const numeric = typeof item === "number" ? item : Number(item);
    let found: T | undefined;

    if (Number.isInteger(numeric) && numeric > 0) {
      found = options.find((option) => option.id === numeric);
    } else if (typeof item === "string") {
      found = options.find((option) => option.handle === item);
    }

    if (found && !ids.includes(found.id)) {
      ids.push(found.id);
    }
  }

  return ids;
}

const availableEntryTypes = computed(() => {
  if (draftSectionIds.value.length === 0) {
    return props.entryTypes;
  }

  const allowedIds = new Set(
    props.sections
      .filter((section) => draftSectionIds.value.includes(section.id))
      .flatMap((section) => section.entryTypeIds ?? []),
  );

  return props.entryTypes.filter((entryType) => allowedIds.has(entryType.id));
});

const availableCustomFields = computed<EntryFieldOption[]>(() => {
  const targetTypes =
    draftEntryTypeIds.value.length > 0
      ? availableEntryTypes.value.filter((type) => draftEntryTypeIds.value.includes(type.id))
      : availableEntryTypes.value;

  const seen = new Set<string>();
  const list: EntryFieldOption[] = [];

  for (const entryType of targetTypes) {
    for (const field of entryType.fields ?? []) {
      if (field.kind === "matrix" || seen.has(field.handle)) {
        continue;
      }

      seen.add(field.handle);
      list.push(field);
    }
  }

  return list;
});

const filteredSections = computed(() => {
  const query = sectionSearch.value.trim().toLowerCase();

  return query === ""
    ? props.sections
    : props.sections.filter((section) => section.name.toLowerCase().includes(query));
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

const selectedAuthorName = computed(() => {
  const raw = (draftBuiltIn.value.authorId ?? "").trim();

  if (raw === "") {
    return "Any author";
  }

  const id = Number(raw);

  return Number.isInteger(id)
    ? (props.authors.find((author) => author.id === id)?.name ?? raw)
    : raw;
});

watch(tab, () => {
  authorOpen.value = false;
});

watch(availableCustomFields, (fields) => {
  if (!fields.some((field) => field.handle === nextFieldHandle.value)) {
    nextFieldHandle.value = fields[0]?.handle ?? "";
  }
});

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) {
      return;
    }

    tab.value = "scope";
    sectionSearch.value = "";
    entryTypeSearch.value = "";
    authorSearch.value = "";
    authorOpen.value = false;

    const rawLimit = props.settings.limit;

    draftLimit.value =
      typeof rawLimit === "number" || typeof rawLimit === "string" ? String(rawLimit) : "";

    draftStatus.value = typeof props.settings.status === "string" ? props.settings.status : "";

    const rawSite = props.settings.siteId;

    draftSiteId.value = typeof rawSite === "number" && rawSite > 0 ? rawSite : null;
    draftSectionIds.value = resolveIds(
      props.sections,
      props.settings.sections,
      props.settings.section,
    );
    draftEntryTypeIds.value = resolveIds(
      availableEntryTypes.value,
      props.settings.entryTypes,
      props.settings.entryType,
    );

    const rawTwig = props.settings.criteriaTwig;

    draftCriteriaTwig.value = typeof rawTwig === "string" ? rawTwig : "";
    filterMode.value = draftCriteriaTwig.value.trim() !== "" ? "twig" : "builder";

    const criteria =
      props.settings.criteria &&
      typeof props.settings.criteria === "object" &&
      !Array.isArray(props.settings.criteria)
        ? (props.settings.criteria as Record<string, unknown>)
        : {};

    const nextBuiltIn: Record<string, string> = {};
    const nextFields: FieldFilterRow[] = [];

    for (const [key, value] of Object.entries(criteria)) {
      let text = "";

      if (typeof value === "string" || typeof value === "number" || typeof value === "boolean") {
        text = String(value);
      } else if (Array.isArray(value)) {
        text = JSON.stringify(value);
      }

      if (builtInKeys.includes(key)) {
        nextBuiltIn[key] = text;
      } else if (text !== "") {
        nextFields.push({ handle: key, value: text });
      }
    }

    draftBuiltIn.value = nextBuiltIn;
    draftFieldFilters.value = nextFields;
    nextFieldHandle.value = availableCustomFields.value[0]?.handle ?? "";
  },
  { immediate: true },
);

/**
 * Toggles a section ID and drops entry types no longer belonging to selected sections.
 */
function toggleSection(id: number): void {
  const index = draftSectionIds.value.indexOf(id);

  if (index === -1) {
    draftSectionIds.value.push(id);
  } else {
    draftSectionIds.value.splice(index, 1);
  }

  const valid = new Set(availableEntryTypes.value.map((type) => type.id));

  draftEntryTypeIds.value = draftEntryTypeIds.value.filter((typeId) => valid.has(typeId));
}

/**
 * Toggles an entry type ID in the draft selection.
 */
function toggleEntryType(id: number): void {
  const index = draftEntryTypeIds.value.indexOf(id);

  if (index === -1) {
    draftEntryTypeIds.value.push(id);
  } else {
    draftEntryTypeIds.value.splice(index, 1);
  }
}

/**
 * Selects an author ID (or empty for any) and closes the author dropdown.
 */
function selectAuthor(id: string): void {
  draftBuiltIn.value.authorId = id;
  authorOpen.value = false;
  authorSearch.value = "";
}

/**
 * Adds a custom field filter row for the selected field handle.
 */
function addFieldFilter(): void {
  const handle = nextFieldHandle.value || availableCustomFields.value[0]?.handle;

  if (!handle || draftFieldFilters.value.some((row) => row.handle === handle)) {
    return;
  }

  draftFieldFilters.value.push({ handle, value: "" });
}

/**
 * Removes a custom field filter row by index.
 */
function removeFieldFilter(index: number): void {
  draftFieldFilters.value.splice(index, 1);
}

/**
 * Formats a variable path as a Twig expression token.
 */
function tokenLabel(path: string): string {
  return path;
}

/**
 * Appends a variable path into the Twig criteria editor.
 */
function insertTwigToken(path: string): void {
  draftCriteriaTwig.value = `${draftCriteriaTwig.value}${path}`;
}

/**
 * Commits the modal's draft query settings back to the step.
 */
function apply(): void {
  const next: Record<string, unknown> = {};
  const parsedLimit = Number(String(draftLimit.value).trim());

  if (Number.isInteger(parsedLimit) && parsedLimit > 0) {
    next.limit = parsedLimit;
  }

  if (draftSectionIds.value.length > 0) {
    next.sections = [...draftSectionIds.value];
  }

  if (draftEntryTypeIds.value.length > 0) {
    next.entryTypes = [...draftEntryTypeIds.value];
  }

  if (draftSiteId.value !== null) {
    next.siteId = draftSiteId.value;
  }

  if (draftStatus.value !== "") {
    next.status = draftStatus.value;
  }

  if (filterMode.value === "twig") {
    if (draftCriteriaTwig.value.trim() !== "") {
      next.criteriaTwig = draftCriteriaTwig.value;
    }
  } else {
    const criteria: Record<string, string> = {};

    for (const [key, value] of Object.entries(draftBuiltIn.value)) {
      if (value.trim() !== "") {
        criteria[key] = value;
      }
    }

    for (const row of draftFieldFilters.value) {
      if (row.handle !== "" && row.value.trim() !== "") {
        criteria[row.handle] = row.value;
      }
    }

    if (Object.keys(criteria).length > 0) {
      next.criteria = criteria;
    }
  }

  emit("apply", next);
}
</script>

<template>
  <craft-dialog
    class="find-entries-modal"
    :open.prop="open"
    label="Configure Find entries"
    close-on-outside-click
    @craft-hide="emit('close')"
  >
    <div v-if="open" class="find-modal-body">
      <div class="modal-tabs" role="tablist">
        <button
          type="button"
          role="tab"
          class="modal-tab tab-scope"
          :aria-selected="tab === 'scope'"
          :class="{ active: tab === 'scope' }"
          @click="tab = 'scope'"
        >
          Scope
        </button>
        <button
          type="button"
          role="tab"
          class="modal-tab tab-filters"
          :aria-selected="tab === 'filters'"
          :class="{ active: tab === 'filters' }"
          @click="tab = 'filters'"
        >
          Filters
        </button>
      </div>

      <div v-if="tab === 'scope'" class="setup-grid">
        <div class="setup-col">
          <div class="setup-group">
            <label class="field-label">
              Limit *
              <input
                v-model="draftLimit"
                class="native-input full-input find-limit-input"
                :class="{ 'is-missing': isLimitMissing }"
                type="number"
                min="1"
                required
                placeholder="10"
              />
            </label>
            <p class="hint small-hint">Maximum number of entries to return.</p>
          </div>

          <div class="setup-group">
            <label class="field-label">
              Status
              <select v-model="draftStatus" class="native full-input find-status-select">
                <option value="">Live (default)</option>
                <option value="any">Any status</option>
                <option value="disabled">Disabled</option>
                <option value="pending">Pending</option>
                <option value="expired">Expired</option>
              </select>
            </label>
          </div>

          <div v-if="sites.length > 0" class="setup-group">
            <label class="field-label">
              Site
              <select
                class="native full-input find-site-select"
                :value="draftSiteId ?? ''"
                @change="
                  draftSiteId = ($event.target as HTMLSelectElement).value
                    ? Number(($event.target as HTMLSelectElement).value)
                    : null
                "
              >
                <option value="">All sites</option>
                <option v-for="site in sites" :key="site.id" :value="site.id">
                  {{ site.name }}
                </option>
              </select>
            </label>
          </div>
        </div>

        <div class="setup-col">
          <div class="setup-group">
            <p class="setup-label">Sections (optional)</p>
            <input
              v-model="sectionSearch"
              class="native-input full-input find-section-search"
              type="search"
              placeholder="Search sections"
              aria-label="Search sections"
            />
            <div class="picker-list">
              <label
                v-for="section in filteredSections"
                :key="section.id"
                class="choice picker-row"
              >
                <input
                  type="checkbox"
                  :checked="draftSectionIds.includes(section.id)"
                  @change="toggleSection(section.id)"
                />
                {{ section.name }}
              </label>
              <p v-if="filteredSections.length === 0" class="hint small-hint">No sections match.</p>
            </div>
          </div>

          <div class="setup-group">
            <p class="setup-label">Entry types (optional)</p>
            <input
              v-model="entryTypeSearch"
              class="native-input full-input find-type-search"
              type="search"
              placeholder="Search entry types"
              aria-label="Search entry types"
            />
            <div class="picker-list">
              <label
                v-for="entryType in filteredEntryTypes"
                :key="entryType.id"
                class="choice picker-row"
              >
                <input
                  type="checkbox"
                  :checked="draftEntryTypeIds.includes(entryType.id)"
                  @change="toggleEntryType(entryType.id)"
                />
                {{ entryType.name }}
              </label>
              <p v-if="filteredEntryTypes.length === 0" class="hint small-hint">
                No entry types match.
              </p>
            </div>
          </div>
        </div>
      </div>

      <div v-else class="filters-tab">
        <div class="mode-switch">
          <button
            type="button"
            class="mode-btn mode-builder"
            :class="{ active: filterMode === 'builder' }"
            @click="filterMode = 'builder'"
          >
            Visual filters
          </button>
          <button
            type="button"
            class="mode-btn mode-twig"
            :class="{ active: filterMode === 'twig' }"
            @click="filterMode = 'twig'"
          >
            Twig array
          </button>
        </div>

        <div v-if="filterMode === 'builder'" class="builder-filters">
          <div class="setup-grid">
            <div class="setup-col">
              <label class="field-label">
                Search
                <input
                  v-model="draftBuiltIn.search"
                  class="native-input full-input filter-search-input"
                  type="text"
                  placeholder="Keywords or {{ entry_saved.data.entry.title }}"
                />
              </label>
              <label class="field-label">
                Title
                <input
                  v-model="draftBuiltIn.title"
                  class="native-input full-input filter-title-input"
                  type="text"
                  placeholder="Exact title or Twig"
                />
              </label>
              <label class="field-label">
                Slug
                <input
                  v-model="draftBuiltIn.slug"
                  class="native-input full-input filter-slug-input"
                  type="text"
                  placeholder="my-entry-slug"
                />
              </label>
              <label class="field-label">
                Post date
                <input
                  v-model="draftBuiltIn.postDate"
                  class="native-input full-input filter-post-date"
                  type="text"
                  placeholder=">= 2026-01-01"
                />
              </label>
              <label class="field-label">
                Related to
                <input
                  v-model="draftBuiltIn.relatedTo"
                  class="native-input full-input filter-related-to"
                  type="text"
                  placeholder="Element ID(s) or {{ entry_saved.data.entry.id }}"
                />
              </label>
            </div>

            <div class="setup-col">
              <label class="field-label">
                Expiry date
                <input
                  v-model="draftBuiltIn.expiryDate"
                  class="native-input full-input filter-expiry-date"
                  type="text"
                  placeholder="<= 2026-12-31"
                />
              </label>
              <label class="field-label">
                Order by
                <input
                  v-model="draftBuiltIn.orderBy"
                  class="native-input full-input filter-order-by"
                  type="text"
                  placeholder="postDate desc"
                />
              </label>
              <div class="setup-group author-dropdown">
                <p class="setup-label">Author (optional)</p>
                <button
                  type="button"
                  class="native full-input dropdown-trigger filter-author-trigger"
                  :aria-expanded="authorOpen"
                  @click="authorOpen = !authorOpen"
                >
                  {{ selectedAuthorName }}
                </button>
                <div
                  v-if="authorOpen"
                  class="dropdown-panel"
                  @keydown.esc.stop="authorOpen = false"
                >
                  <input
                    v-model="authorSearch"
                    class="native-input full-input filter-author-search"
                    type="search"
                    placeholder="Search authors"
                    aria-label="Search authors"
                  />
                  <div class="dropdown-options">
                    <button
                      type="button"
                      class="dropdown-option"
                      :class="{ selected: !draftBuiltIn.authorId }"
                      @click="selectAuthor('')"
                    >
                      Any author
                    </button>
                    <button
                      v-for="author in filteredAuthors"
                      :key="author.id"
                      type="button"
                      class="dropdown-option"
                      :class="{ selected: draftBuiltIn.authorId === String(author.id) }"
                      @click="selectAuthor(String(author.id))"
                    >
                      {{ author.name }}
                    </button>
                    <p v-if="filteredAuthors.length === 0" class="hint small-hint">
                      No authors match.
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="setup-group custom-field-filters">
            <p class="setup-label">Custom field filters</p>
            <div v-if="availableCustomFields.length > 0" class="field-filter-bar">
              <select v-model="nextFieldHandle" class="native full-input field-filter-select">
                <option
                  v-for="field in availableCustomFields"
                  :key="field.handle"
                  :value="field.handle"
                >
                  {{ field.name }} ({{ field.handle }})
                </option>
              </select>
              <craft-button type="button" class="add-field-filter" @click="addFieldFilter">
                Add
              </craft-button>
            </div>
            <p v-else class="hint small-hint">No custom fields available for current scope.</p>

            <div v-for="(row, index) in draftFieldFilters" :key="index" class="field-filter-row">
              <span class="field-filter-handle">{{ row.handle }}</span>
              <input
                v-model="row.value"
                class="native-input full-input field-filter-value"
                type="text"
                placeholder="Value or {{ ... }}"
              />
              <button type="button" class="remove-filter-btn" @click="removeFieldFilter(index)">
                Remove
              </button>
            </div>
          </div>
        </div>

        <div v-else class="twig-criteria-pane">
          <p class="hint small-hint">
            Write a Twig hash (e.g.
            <code>{ search: entry_saved.data.entry.title, postDate: '>= 2026-01-01' }</code>) or a
            full Twig template returning JSON. Allowed keys: standard entry filters and custom field
            handles.
          </p>
          <textarea
            v-model="draftCriteriaTwig"
            class="native-input twig-criteria-input"
            rows="7"
            spellcheck="false"
            placeholder="{ search: entry_saved.data.entry.title, postDate: '>= 2026-01-01' }"
          />
          <div class="mapping-data">
            <p class="group">Available data</p>
            <div v-for="group in dataGroups" :key="group.label" class="mapping-data-group">
              <p class="mapping-data-label">{{ group.label }}</p>
              <div class="tokens">
                <button
                  v-for="path in group.paths"
                  :key="path"
                  type="button"
                  class="token twig-filter-token"
                  @click="insertTwigToken(path)"
                >
                  {{ tokenLabel(path) }}
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div slot="footer" class="modal-footer">
      <craft-button type="button" class="find-modal-cancel" @click="emit('close')">
        Cancel
      </craft-button>
      <craft-button type="button" variant="primary" class="find-modal-apply" @click="apply">
        Done
      </craft-button>
    </div>
  </craft-dialog>
</template>

<style scoped>
.find-entries-modal {
  --c-dialog-inline-size: min(94vw, 56rem);
  --c-dialog-max-inline-size: min(94vw, 56rem);
}

.find-modal-body {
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

.setup-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 1.5rem;
}

.setup-col {
  display: flex;
  flex-direction: column;
  gap: 0.85rem;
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

.field-label {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  font-size: 0.85rem;
  font-weight: 500;
}

.full-input {
  width: 100%;
  box-sizing: border-box;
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

.filters-tab {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.builder-filters {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.custom-field-filters {
  padding-block-start: 0.75rem;
  border-top: 1px solid var(--c-color-border-quiet);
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

.mode-switch {
  display: inline-flex;
  align-self: flex-start;
  padding: 0.2rem;
  background: var(--c-surface-sunken);
  border-radius: 6px;
}

.mode-btn {
  padding: 0.35rem 0.75rem;
  font-size: 0.8rem;
  font-weight: 600;
  color: var(--c-text-quiet);
  background: none;
  border: 0;
  border-radius: 4px;
  cursor: pointer;
}

.mode-btn.active {
  color: var(--c-text-normal);
  background: var(--c-surface-raised);
  box-shadow: var(--c-shadow-sm);
}

.field-filter-bar {
  display: flex;
  gap: 0.5rem;
  align-items: center;
}

.field-filter-row {
  display: grid;
  grid-template-columns: auto 1fr auto;
  gap: 0.5rem;
  align-items: center;
}

.field-filter-handle {
  font-family: ui-monospace, monospace;
  font-size: 0.75rem;
  color: var(--c-text-quiet);
}

.remove-filter-btn {
  padding: 0;
  font-size: 0.8rem;
  color: var(--c-color-danger-on-quiet);
  background: none;
  border: 0;
  cursor: pointer;
}

.twig-criteria-pane {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.twig-criteria-input {
  width: 100%;
  box-sizing: border-box;
  font-family: ui-monospace, monospace;
  font-size: 0.85rem;
  line-height: 1.5;
  resize: vertical;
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

.choice {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.875rem;
}

.hint {
  color: var(--c-text-quiet);
}

.small-hint {
  margin: 0;
  font-size: 0.8rem;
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
