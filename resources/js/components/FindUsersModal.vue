<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { resolveOptionIds } from "../editor/utils";
import type { DataGroup, EntryFieldOption, Option } from "../editor/types";

interface FieldFilterRow {
  handle: string;
  value: string;
}

const props = defineProps<{
  open: boolean;
  settings: Record<string, unknown>;
  userGroups: Option[];
  userFields: EntryFieldOption[];
  dataGroups: DataGroup[];
}>();

const emit = defineEmits<{
  close: [];
  apply: [settings: Record<string, unknown>];
}>();

const builtInKeys = [
  "search",
  "username",
  "email",
  "fullName",
  "firstName",
  "lastName",
  "affiliatedSiteId",
  "relatedTo",
  "dateCreated",
  "lastLoginDate",
  "orderBy",
  "offset",
];

const tab = ref<"scope" | "filters">("scope");
const filterMode = ref<"builder" | "twig">("builder");
const groupSearch = ref("");

const draftLimit = ref("");
const draftStatus = ref("");
const draftAdmin = ref<"" | "true" | "false">("");
const draftGroupIds = ref<number[]>([]);
const draftBuiltIn = ref<Record<string, string>>({});
const draftFieldFilters = ref<FieldFilterRow[]>([]);
const draftCriteriaTwig = ref("");
const nextFieldHandle = ref("");

const isLimitMissing = computed(() => {
  const parsed = Number(String(draftLimit.value).trim());

  return !Number.isInteger(parsed) || parsed < 1 || parsed > 1000;
});

const availableCustomFields = computed<EntryFieldOption[]>(() =>
  props.userFields.filter((field) => field.kind !== "matrix"),
);

const filteredGroups = computed(() => {
  const query = groupSearch.value.trim().toLowerCase();

  return query === ""
    ? props.userGroups
    : props.userGroups.filter((group) => group.name.toLowerCase().includes(query));
});

/**
 * Resolves a stored group ID or handle list into numeric option IDs.
 */
function resolveGroupIds(plural: unknown, singular: unknown): number[] {
  if (Array.isArray(plural) && plural.length > 0) {
    return resolveOptionIds(props.userGroups, plural);
  }

  return singular ? resolveOptionIds(props.userGroups, [singular]) : [];
}

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) {
      return;
    }

    tab.value = "scope";
    groupSearch.value = "";

    const rawLimit = props.settings.limit;

    draftLimit.value =
      typeof rawLimit === "number" || typeof rawLimit === "string" ? String(rawLimit) : "";

    draftStatus.value = typeof props.settings.status === "string" ? props.settings.status : "";

    if (props.settings.admin === true) {
      draftAdmin.value = "true";
    } else if (props.settings.admin === false) {
      draftAdmin.value = "false";
    } else {
      draftAdmin.value = "";
    }

    draftGroupIds.value = resolveGroupIds(props.settings.groups, props.settings.group);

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
 * Toggles a user group ID in the draft selection.
 */
function toggleGroup(id: number): void {
  const index = draftGroupIds.value.indexOf(id);

  if (index === -1) {
    draftGroupIds.value.push(id);
  } else {
    draftGroupIds.value.splice(index, 1);
  }
}

/**
 * Adds a custom field filter row for the selected user field handle.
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
 * Appends a variable path into the Twig criteria editor.
 */
function insertTwigToken(path: string): void {
  draftCriteriaTwig.value = `${draftCriteriaTwig.value}${path}`;
}

/**
 * Commits the modal's draft user query settings back to the step.
 */
function apply(): void {
  const next: Record<string, unknown> = {};
  const parsedLimit = Number(String(draftLimit.value).trim());

  if (Number.isInteger(parsedLimit) && parsedLimit >= 1 && parsedLimit <= 1000) {
    next.limit = parsedLimit;
  }

  if (draftGroupIds.value.length > 0) {
    next.groups = [...draftGroupIds.value];
  }

  if (draftStatus.value !== "") {
    next.status = draftStatus.value;
  }

  if (draftAdmin.value === "true") {
    next.admin = true;
  } else if (draftAdmin.value === "false") {
    next.admin = false;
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
    class="find-users-modal"
    :open.prop="open"
    label="Configure Find users"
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
                class="native-input full-input find-users-limit-input"
                :class="{ 'is-missing': isLimitMissing }"
                type="number"
                min="1"
                max="1000"
                required
                placeholder="10"
              />
            </label>
            <p class="hint small-hint">Maximum number of users to return (1–1000).</p>
          </div>

          <div class="setup-group">
            <label class="field-label">
              Status
              <select v-model="draftStatus" class="native full-input find-users-status-select">
                <option value="">Active (default)</option>
                <option value="any">Any status</option>
                <option value="active">Active</option>
                <option value="pending">Pending</option>
                <option value="suspended">Suspended</option>
                <option value="locked">Locked</option>
                <option value="inactive">Inactive</option>
                <option value="credentialed">Credentialed</option>
              </select>
            </label>
          </div>

          <div class="setup-group">
            <label class="field-label">
              Admin
              <select v-model="draftAdmin" class="native full-input find-users-admin-select">
                <option value="">Any</option>
                <option value="true">Admins only</option>
                <option value="false">Non-admins only</option>
              </select>
            </label>
          </div>
        </div>

        <div class="setup-col">
          <div class="setup-group">
            <p class="setup-label">User groups (optional)</p>
            <template v-if="userGroups.length > 0">
              <input
                v-model="groupSearch"
                class="native-input full-input find-users-group-search"
                type="search"
                placeholder="Search user groups"
                aria-label="Search user groups"
              />
              <div class="picker-list">
                <label v-for="group in filteredGroups" :key="group.id" class="choice picker-row">
                  <input
                    type="checkbox"
                    :checked="draftGroupIds.includes(group.id)"
                    @change="toggleGroup(group.id)"
                  />
                  {{ group.name }}
                </label>
                <p v-if="filteredGroups.length === 0" class="hint small-hint">
                  No user groups match.
                </p>
              </div>
            </template>
            <p v-else class="hint small-hint">No user groups available (requires Craft Pro).</p>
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
                  placeholder="Keywords or {{ user_saved.data.user.email }}"
                />
              </label>
              <label class="field-label">
                Username
                <input
                  v-model="draftBuiltIn.username"
                  class="native-input full-input filter-username-input"
                  type="text"
                  placeholder="Exact username or Twig"
                />
              </label>
              <label class="field-label">
                Email
                <input
                  v-model="draftBuiltIn.email"
                  class="native-input full-input filter-email-input"
                  type="text"
                  placeholder="user@example.com or Twig"
                />
              </label>
              <label class="field-label">
                Full name
                <input
                  v-model="draftBuiltIn.fullName"
                  class="native-input full-input filter-fullname-input"
                  type="text"
                  placeholder="Full name or Twig"
                />
              </label>
              <label class="field-label">
                First name
                <input
                  v-model="draftBuiltIn.firstName"
                  class="native-input full-input filter-firstname-input"
                  type="text"
                  placeholder="First name or Twig"
                />
              </label>
              <label class="field-label">
                Last name
                <input
                  v-model="draftBuiltIn.lastName"
                  class="native-input full-input filter-lastname-input"
                  type="text"
                  placeholder="Last name or Twig"
                />
              </label>
            </div>

            <div class="setup-col">
              <label class="field-label">
                Related to
                <input
                  v-model="draftBuiltIn.relatedTo"
                  class="native-input full-input filter-related-to"
                  type="text"
                  placeholder="Element ID(s) or {{ entry_saved.data.entry.id }}"
                />
              </label>
              <label class="field-label">
                Date created
                <input
                  v-model="draftBuiltIn.dateCreated"
                  class="native-input full-input filter-date-created"
                  type="text"
                  placeholder=">= 2026-01-01"
                />
              </label>
              <label class="field-label">
                Last login date
                <input
                  v-model="draftBuiltIn.lastLoginDate"
                  class="native-input full-input filter-last-login-date"
                  type="text"
                  placeholder=">= 2026-01-01"
                />
              </label>
              <label class="field-label">
                Affiliated site ID
                <input
                  v-model="draftBuiltIn.affiliatedSiteId"
                  class="native-input full-input filter-affiliated-site"
                  type="text"
                  placeholder="Site ID or Twig"
                />
              </label>
              <label class="field-label">
                Order by
                <input
                  v-model="draftBuiltIn.orderBy"
                  class="native-input full-input filter-order-by"
                  type="text"
                  placeholder="dateCreated desc"
                />
              </label>
              <label class="field-label">
                Offset
                <input
                  v-model="draftBuiltIn.offset"
                  class="native-input full-input filter-offset-input"
                  type="text"
                  placeholder="0"
                />
              </label>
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
            <p v-else class="hint small-hint">No custom user fields available.</p>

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
            <code>{ search: user_saved.data.user.email, orderBy: 'dateCreated desc' }</code>) or a
            full Twig template returning JSON. Allowed keys: standard user filters and non-Matrix
            user custom field handles.
          </p>
          <textarea
            v-model="draftCriteriaTwig"
            class="native-input twig-criteria-input"
            rows="7"
            spellcheck="false"
            placeholder="{ search: user_saved.data.user.email, orderBy: 'dateCreated desc' }"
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
                  {{ path }}
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div slot="footer" class="modal-footer">
      <craft-button type="button" class="find-users-modal-cancel" @click="emit('close')">
        Cancel
      </craft-button>
      <craft-button type="button" variant="primary" class="find-users-modal-apply" @click="apply">
        Done
      </craft-button>
    </div>
  </craft-dialog>
</template>

<style scoped>
.find-users-modal {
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
  max-height: 11rem;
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
