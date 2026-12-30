<script setup lang="ts">
import { computed, ref, watch } from "vue";
import EntryFieldEditor from "./EntryFieldEditor.vue";
import { twigToggleKinds } from "../editor/catalog";
import { resolveOptionIds } from "../editor/utils";
import type { DataGroup, EntryFieldOption, Option } from "../editor/types";

const props = defineProps<{
  open: boolean;
  settings: Record<string, unknown>;
  userGroups: Option[];
  userFields: EntryFieldOption[];
  dataGroups: DataGroup[];
  hasUserTrigger: boolean;
}>();

const emit = defineEmits<{
  close: [];
  apply: [settings: Record<string, unknown>];
}>();

const tab = ref<"setup" | "fields">("setup");
const groupSearch = ref("");
const fieldSearch = ref("");
const activeHandle = ref<string | null>(null);
const twigHandles = ref<Record<string, boolean>>({});

const draftUser = ref("");
const draftFullName = ref("");
const draftFirstName = ref("");
const draftLastName = ref("");
const draftStatus = ref("");
const draftGroupsMode = ref<"keep" | "replace" | "clear">("keep");
const draftGroupIds = ref<number[]>([]);
const draftFields = ref<Record<string, unknown>>({});

const filteredGroups = computed(() => {
  const query = groupSearch.value.trim().toLowerCase();

  return query === ""
    ? props.userGroups
    : props.userGroups.filter((group) => group.name.toLowerCase().includes(query));
});

const filteredFields = computed(() => {
  const query = fieldSearch.value.trim().toLowerCase();

  return query === ""
    ? props.userFields
    : props.userFields.filter(
        (field) =>
          field.name.toLowerCase().includes(query) || field.handle.toLowerCase().includes(query),
      );
});

const activeField = computed(
  () => props.userFields.find((field) => field.handle === activeHandle.value) ?? null,
);

const mappedCount = computed(
  () => props.userFields.filter((field) => isMapped(field.handle)).length,
);

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) {
      return;
    }

    tab.value = "setup";
    groupSearch.value = "";
    fieldSearch.value = "";

    draftUser.value =
      typeof props.settings.user === "string" || typeof props.settings.user === "number"
        ? String(props.settings.user)
        : "";
    draftFullName.value =
      typeof props.settings.fullName === "string" ? props.settings.fullName : "";
    draftFirstName.value =
      typeof props.settings.firstName === "string" ? props.settings.firstName : "";
    draftLastName.value =
      typeof props.settings.lastName === "string" ? props.settings.lastName : "";
    draftStatus.value = typeof props.settings.status === "string" ? props.settings.status : "";

    const rawGroups = props.settings.groups;

    if (!Object.hasOwn(props.settings, "groups") || rawGroups === null || rawGroups === "") {
      draftGroupsMode.value = "keep";
      draftGroupIds.value = [];
    } else if (Array.isArray(rawGroups)) {
      draftGroupsMode.value = rawGroups.length === 0 ? "clear" : "replace";
      draftGroupIds.value = resolveOptionIds(props.userGroups, rawGroups);
    } else if (typeof rawGroups === "string") {
      const parsed = resolveOptionIds(
        props.userGroups,
        rawGroups.split(",").map((part) => part.trim()),
      );

      draftGroupsMode.value = parsed.length > 0 ? "replace" : "keep";
      draftGroupIds.value = parsed;
    } else {
      draftGroupsMode.value = "keep";
      draftGroupIds.value = [];
    }

    const rawFields = props.settings.fields;

    draftFields.value =
      rawFields && typeof rawFields === "object" && !Array.isArray(rawFields)
        ? (JSON.parse(JSON.stringify(rawFields)) as Record<string, unknown>)
        : {};

    initTwigHandles();
    activeHandle.value = props.userFields[0]?.handle ?? null;
  },
  { immediate: true },
);

/**
 * Marks structured fields that already contain Twig syntax to open in Twig mode.
 */
function initTwigHandles(): void {
  twigHandles.value = {};

  for (const field of props.userFields) {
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
 * Toggles a user group ID in the replacement selection.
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
    const field = props.userFields.find((item) => item.handle === handle);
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
 * Commits the modal's draft user update settings back to the step.
 */
function apply(): void {
  const next: Record<string, unknown> = {};

  if (draftUser.value.trim() !== "") {
    next.user = draftUser.value;
  }

  if (draftFullName.value.trim() !== "") {
    next.fullName = draftFullName.value;
  }

  if (draftFirstName.value.trim() !== "") {
    next.firstName = draftFirstName.value;
  }

  if (draftLastName.value.trim() !== "") {
    next.lastName = draftLastName.value;
  }

  if (props.userGroups.length > 0) {
    if (draftGroupsMode.value === "clear") {
      next.groups = [];
    } else if (draftGroupsMode.value === "replace") {
      next.groups = [...draftGroupIds.value];
    }
  } else if (props.settings.groups !== undefined) {
    next.groups = props.settings.groups;
  }

  if (draftStatus.value !== "") {
    next.status = draftStatus.value;
  }

  const cleanedFields: Record<string, unknown> = {};

  for (const field of props.userFields) {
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
    class="update-user-modal"
    :open.prop="open"
    label="Configure Update user"
    close-on-outside-click
    @craft-hide="emit('close')"
  >
    <div v-if="open" class="user-modal-body">
      <div class="modal-tabs" role="tablist">
        <button
          type="button"
          role="tab"
          class="modal-tab tab-setup"
          :aria-selected="tab === 'setup'"
          :class="{ active: tab === 'setup' }"
          @click="tab = 'setup'"
        >
          Profile &amp; Status
        </button>
        <button
          type="button"
          role="tab"
          class="modal-tab tab-fields"
          :aria-selected="tab === 'fields'"
          :class="{ active: tab === 'fields' }"
          @click="tab = 'fields'"
        >
          Fields
          <craft-badge v-if="mappedCount > 0">{{ mappedCount }}</craft-badge>
        </button>
      </div>

      <div v-if="tab === 'setup'" class="setup-grid">
        <div class="setup-col">
          <div class="setup-group">
            <label class="mapping-sublabel">
              User ID{{ hasUserTrigger ? "" : " *" }}
              <input
                v-model="draftUser"
                class="native-input mapping-input update-user-id-input"
                :class="{ 'is-missing': !hasUserTrigger && draftUser.trim() === '' }"
                type="text"
                :required="!hasUserTrigger"
                placeholder="{{ user_saved.data.user.id }}"
              />
            </label>
            <p class="hint mapping-hint">
              <template v-if="hasUserTrigger">
                Leave blank to target the triggering user, or enter a user ID or Twig expression.
              </template>
              <template v-else>
                Required. Enter a user ID or Twig expression like
                <code>&#123;&#123; find_users.data.ids[0] &#125;&#125;</code>.
              </template>
            </p>
          </div>

          <div class="setup-group">
            <label class="mapping-sublabel">
              Full name
              <input
                v-model="draftFullName"
                class="native-input mapping-input update-user-fullname-input"
                type="text"
                placeholder="{{ user_saved.data.user.fullName }}"
              />
            </label>
            <label class="mapping-sublabel">
              First name
              <input
                v-model="draftFirstName"
                class="native-input mapping-input update-user-firstname-input"
                type="text"
                placeholder="{{ user_saved.data.user.firstName }}"
              />
            </label>
            <label class="mapping-sublabel">
              Last name
              <input
                v-model="draftLastName"
                class="native-input mapping-input update-user-lastname-input"
                type="text"
                placeholder="{{ user_saved.data.user.lastName }}"
              />
            </label>
            <p class="hint mapping-hint">
              Leave blank to keep current. Supports Twig. Credentials, email, username, admin and
              permissions cannot be changed here.
            </p>
          </div>
        </div>

        <div class="setup-col">
          <div class="setup-group">
            <label class="mapping-sublabel">
              Account status
              <select v-model="draftStatus" class="native mapping-select update-user-status-select">
                <option value="">Keep current</option>
                <option value="activate">Activate</option>
                <option value="deactivate">Deactivate</option>
                <option value="suspend">Suspend</option>
                <option value="unsuspend">Unsuspend</option>
                <option value="unlock">Unlock</option>
              </select>
            </label>
            <p class="hint mapping-hint">
              Suspending or deactivating admin users is blocked at runtime.
            </p>
          </div>

          <div class="setup-group">
            <p class="setup-label">User groups</p>
            <template v-if="userGroups.length > 0">
              <select
                v-model="draftGroupsMode"
                class="native mapping-select update-user-groups-mode"
                aria-label="User groups mode"
              >
                <option value="keep">Keep current groups</option>
                <option value="replace">Replace with selected groups</option>
                <option value="clear">Remove all groups</option>
              </select>
              <template v-if="draftGroupsMode === 'replace'">
                <input
                  v-model="groupSearch"
                  class="native-input mapping-search update-user-group-search"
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
                  <p v-if="filteredGroups.length === 0" class="hint mapping-hint">
                    No user groups match.
                  </p>
                </div>
                <p v-if="draftGroupIds.length === 0" class="hint mapping-hint">
                  No groups selected — saving will remove all groups from the user.
                </p>
              </template>
              <p v-else-if="draftGroupsMode === 'clear'" class="hint mapping-hint">
                All group memberships will be removed from the user.
              </p>
            </template>
            <p v-else class="hint mapping-hint">User groups require Craft Pro.</p>
          </div>

          <div v-if="userFields.length > 0" class="setup-group">
            <craft-button type="button" class="goto-fields" @click="tab = 'fields'">
              Continue to Fields →
            </craft-button>
          </div>
        </div>
      </div>

      <div v-else class="fields-tab">
        <div v-if="userFields.length > 0" class="mapping-layout">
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
          </div>
        </div>
        <p v-else class="hint">No custom user fields configured.</p>
      </div>
    </div>

    <div slot="footer" class="modal-footer">
      <craft-button type="button" class="update-user-modal-cancel" @click="emit('close')">
        Cancel
      </craft-button>
      <craft-button type="button" variant="primary" class="update-user-modal-apply" @click="apply">
        Done
      </craft-button>
    </div>
  </craft-dialog>
</template>

<style scoped>
.update-user-modal {
  --c-dialog-inline-size: min(94vw, 60rem);
  --c-dialog-max-inline-size: min(94vw, 60rem);
}

.user-modal-body {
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

.fields-tab {
  display: flex;
  flex-direction: column;
  gap: 1rem;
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
.mapping-select {
  width: 100%;
  box-sizing: border-box;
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
