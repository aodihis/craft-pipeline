<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { isEntryTrigger, scheduleFrequencies, triggers, weekdays } from "../editor/catalog";
import {
  isFieldMissing,
  isValidDayOfMonth,
  selectedOptions,
  stringSetting,
  triggerEntryTypes,
} from "../editor/graph";
import type {
  CustomTriggerDefinition,
  EntryTypeOption,
  Field,
  Option,
  SectionOption,
  Trigger,
  TriggerDefinition,
} from "../editor/types";

const props = withDefaults(
  defineProps<{
    trigger: Trigger;
    canRemove: boolean;
    serverError: string | null;
    handleError: string | null;
    sections: SectionOption[];
    entryTypes: EntryTypeOption[];
    sites: Option[];
    volumes: Option[];
    userGroups?: Option[];
    customTriggers?: CustomTriggerDefinition[];
  }>(),
  {
    userGroups: () => [],
    customTriggers: () => [],
  },
);

const emit = defineEmits<{
  typeChange: [trigger: Trigger];
  remove: [id: string];
}>();

const filterModal = ref<"sections" | "entryTypes" | null>(null);
const filterSearch = ref("");
const draftFilterIds = ref<number[]>([]);

watch(
  () => props.trigger.id,
  () => {
    filterModal.value = null;
  },
);

/**
 * Returns sections eligible for the trigger (excluding Single sections for entryCreated).
 */
function selectableSections(): SectionOption[] {
  return props.trigger.type === "entryCreated"
    ? props.sections.filter((section) => section.type !== "single")
    : props.sections;
}

/**
 * Returns entry types belonging to the trigger's selected sections.
 */
function availableEntryTypes(): EntryTypeOption[] {
  return triggerEntryTypes(props.trigger, props.sections, props.entryTypes);
}

const modalOptions = computed(() => {
  if (!filterModal.value) {
    return [];
  }

  const source = filterModal.value === "sections" ? selectableSections() : availableEntryTypes();

  const query = filterSearch.value.trim().toLowerCase();

  return query === ""
    ? source
    : source.filter((option) => option.name.toLowerCase().includes(query));
});

/**
 * Adds an ID to a list or removes it when already present.
 */
function toggleId(list: number[], id: number): void {
  const index = list.indexOf(id);

  if (index === -1) {
    list.push(id);
  } else {
    list.splice(index, 1);
  }
}

/**
 * Clears the site filter so it matches all sites and keeps the "All" checkbox checked.
 */
function clearSites(event: Event): void {
  props.trigger.settings.sites = [];
  (event.target as HTMLInputElement).checked = true;
}

/**
 * Clears the volume filter so it matches all volumes and keeps the "All" checkbox checked.
 */
function clearVolumes(event: Event): void {
  props.trigger.settings.volumes = [];
  (event.target as HTMLInputElement).checked = true;
}

/**
 * Clears the user group filter so it matches all users and keeps the "All" checkbox checked.
 */
function clearGroups(event: Event): void {
  props.trigger.settings.groups = [];
  (event.target as HTMLInputElement).checked = true;
}

/**
 * Parses comma-separated changed-field handles for an Entry saved trigger.
 */
function setChangedFields(raw: string): void {
  props.trigger.settings.changedFields = raw
    .split(",")
    .map((item) => item.trim())
    .filter((item) => item !== "");
}

/**
 * Opens the section or entry type picker dialog with the trigger's current selection.
 */
function openFilterModal(kind: "sections" | "entryTypes"): void {
  filterModal.value = kind;
  filterSearch.value = "";
  draftFilterIds.value = [...props.trigger.settings[kind]];
}

/**
 * Clears the draft filter list so it matches all entry types.
 */
function clearDraftFilter(event: Event): void {
  draftFilterIds.value = [];
  (event.target as HTMLInputElement).checked = true;
}

const triggerOptions = computed<TriggerDefinition[]>(() => {
  const options: TriggerDefinition[] = [
    ...triggers,
    ...props.customTriggers.map((custom) => ({
      value: custom.type,
      label: custom.label,
      icon: custom.icon || "bolt",
      about: custom.about,
    })),
  ];

  if (!options.some((option) => option.value === props.trigger.type)) {
    options.push({
      value: props.trigger.type,
      label: props.trigger.type,
      icon: "bolt",
    });
  }

  return options;
});

const activeCustomTrigger = computed<CustomTriggerDefinition | undefined>(() =>
  props.customTriggers.find((custom) => custom.type === props.trigger.type),
);

const customFields = computed<Field[]>(() => activeCustomTrigger.value?.fields ?? []);

/**
 * Updates a numeric custom trigger field setting, storing a number when valid.
 */
function setNumberSetting(key: string, raw: string): void {
  const trimmed = raw.trim();

  if (trimmed === "") {
    delete props.trigger.settings[key];

    return;
  }

  const parsed = Number(trimmed);

  props.trigger.settings[key] = Number.isFinite(parsed) ? parsed : raw;
}

/**
 * Commits the filter dialog selection to the trigger and prunes invalid entry types.
 */
function applyFilterModal(): void {
  if (!filterModal.value) {
    return;
  }

  if (filterModal.value === "sections") {
    props.trigger.settings.sections = [...draftFilterIds.value];

    const validTypes = new Set(availableEntryTypes().map((type) => type.id));

    props.trigger.settings.entryTypes = props.trigger.settings.entryTypes.filter((id) =>
      validTypes.has(id),
    );
  } else {
    props.trigger.settings.entryTypes = [...draftFilterIds.value];
  }

  filterModal.value = null;
}
</script>

<template>
  <p v-if="serverError" class="problem">
    {{ serverError }}
  </p>
  <craft-field label="Runs when">
    <select
      slot="input"
      v-model="trigger.type"
      class="native"
      @change="emit('typeChange', trigger)"
    >
      <option v-for="option in triggerOptions" :key="option.value" :value="option.value">
        {{ option.label }}
      </option>
    </select>
  </craft-field>
  <template v-if="isEntryTrigger(trigger.type)">
    <craft-field label="Sections" required>
      <div
        slot="input"
        class="filter-summary"
        :class="{ 'is-missing': trigger.settings.sections.length === 0 }"
      >
        <div v-if="trigger.settings.sections.length > 0" class="chips">
          <craft-badge
            v-for="section in selectedOptions(trigger.settings.sections, sections)"
            :key="section.id"
          >
            {{ section.name }}
          </craft-badge>
        </div>
        <p v-else class="hint">No sections selected.</p>
        <craft-button type="button" class="choose-sections" @click="openFilterModal('sections')">
          Select sections
        </craft-button>
      </div>
    </craft-field>
    <craft-field
      label="Entry types"
      help-text="Leave on All to match every entry type in the selected sections."
    >
      <div slot="input" class="filter-summary">
        <template v-if="trigger.settings.sections.length > 0">
          <div v-if="trigger.settings.entryTypes.length > 0" class="chips">
            <craft-badge
              v-for="entryType in selectedOptions(trigger.settings.entryTypes, entryTypes)"
              :key="entryType.id"
            >
              {{ entryType.name }}
            </craft-badge>
          </div>
          <p v-else class="hint">All entry types</p>
          <craft-button
            type="button"
            class="choose-entry-types"
            @click="openFilterModal('entryTypes')"
          >
            Select entry types
          </craft-button>
        </template>
        <p v-else class="hint">Select a section first.</p>
      </div>
    </craft-field>
    <craft-field
      v-if="sites.length > 0"
      label="Sites"
      help-text="Leave on All to match every site."
    >
      <div slot="input" class="checklist">
        <label class="choice">
          <input
            type="checkbox"
            :checked="trigger.settings.sites.length === 0"
            @change="clearSites($event)"
          />
          All sites
        </label>
        <label v-for="site in sites" :key="site.id" class="choice">
          <input
            type="checkbox"
            :checked="trigger.settings.sites.includes(site.id)"
            @change="toggleId(trigger.settings.sites, site.id)"
          />
          {{ site.name }}
        </label>
      </div>
    </craft-field>
    <craft-field
      v-if="trigger.type === 'entrySaved'"
      label="Changed fields (optional)"
      help-text="Comma-separated attribute or field handles (e.g. title, summary). Only runs when at least one changed."
    >
      <craft-input
        slot="input"
        class="changed-fields-input"
        :value.prop="trigger.settings.changedFields.join(', ')"
        placeholder="e.g. title, summary"
        @input="setChangedFields(($event.target as HTMLInputElement).value)"
      />
    </craft-field>
  </template>
  <template v-else-if="trigger.type === 'assetSaved'">
    <craft-field
      v-if="volumes.length > 0"
      label="Volumes"
      help-text="Leave on All to match assets saved in any volume."
    >
      <div slot="input" class="checklist">
        <label class="choice">
          <input
            type="checkbox"
            :checked="trigger.settings.volumes.length === 0"
            @change="clearVolumes($event)"
          />
          All volumes
        </label>
        <label v-for="volume in volumes" :key="volume.id" class="choice">
          <input
            type="checkbox"
            :checked="trigger.settings.volumes.includes(volume.id)"
            @change="toggleId(trigger.settings.volumes, volume.id)"
          />
          {{ volume.name }}
        </label>
      </div>
    </craft-field>
  </template>
  <p v-else-if="trigger.type === 'userCreated'" class="hint">
    Runs when a new user account is created.
  </p>
  <template v-else-if="trigger.type === 'userSaved'">
    <craft-field
      v-if="userGroups.length > 0"
      label="User groups"
      help-text="Leave on All to match users in any group."
    >
      <div slot="input" class="checklist">
        <label class="choice">
          <input
            type="checkbox"
            :checked="trigger.settings.groups.length === 0"
            @change="clearGroups($event)"
          />
          All user groups
        </label>
        <label v-for="group in userGroups" :key="group.id" class="choice">
          <input
            type="checkbox"
            :checked="trigger.settings.groups.includes(group.id)"
            @change="toggleId(trigger.settings.groups, group.id)"
          />
          {{ group.name }}
        </label>
      </div>
    </craft-field>
    <craft-field
      label="Changed fields (optional)"
      help-text="Comma-separated user attribute or custom field handles (e.g. fullName, company). Sensitive fields are ignored."
    >
      <craft-input
        slot="input"
        class="changed-fields-input"
        :value.prop="trigger.settings.changedFields.join(', ')"
        placeholder="e.g. fullName, company"
        @input="setChangedFields(($event.target as HTMLInputElement).value)"
      />
    </craft-field>
  </template>
  <template v-else-if="trigger.type === 'schedule'">
    <craft-field label="Schedule">
      <select slot="input" v-model="trigger.settings.frequency" class="native">
        <option v-for="option in scheduleFrequencies" :key="option.value" :value="option.value">
          {{ option.label }}
        </option>
      </select>
    </craft-field>
    <craft-field v-if="trigger.settings.frequency === 'once'" label="Date and time" required>
      <input
        slot="input"
        v-model="trigger.settings.runAt"
        class="native-input"
        :class="{ 'is-missing': trigger.settings.runAt.trim() === '' }"
        type="datetime-local"
      />
    </craft-field>
    <craft-field v-else-if="trigger.settings.frequency === 'weekly'" label="Day of week">
      <select slot="input" v-model.number="trigger.settings.dayOfWeek" class="native">
        <option v-for="(day, index) in weekdays" :key="day" :value="index">
          {{ day }}
        </option>
      </select>
    </craft-field>
    <craft-field v-else-if="trigger.settings.frequency === 'monthly'" label="Day of month">
      <input
        slot="input"
        v-model.number="trigger.settings.dayOfMonth"
        class="native-input"
        :class="{ 'is-missing': !isValidDayOfMonth(trigger.settings.dayOfMonth) }"
        type="number"
        min="1"
        max="31"
        step="1"
      />
    </craft-field>
    <craft-field
      v-if="
        trigger.settings.frequency === 'daily' ||
        trigger.settings.frequency === 'weekly' ||
        trigger.settings.frequency === 'monthly'
      "
      label="Time"
      required
    >
      <input
        slot="input"
        v-model="trigger.settings.time"
        class="native-input"
        :class="{ 'is-missing': trigger.settings.time.trim() === '' }"
        type="time"
      />
    </craft-field>
    <craft-field
      v-else-if="trigger.settings.frequency === 'cron'"
      label="Cron expression"
      help-text="Five fields: minute hour day month weekday."
      required
    >
      <craft-input
        slot="input"
        v-model="trigger.settings.cron"
        :class="{ 'is-missing': trigger.settings.cron.trim() === '' }"
        placeholder="0 9 * * *"
      />
    </craft-field>
  </template>
  <p v-else-if="trigger.type === 'manual'" class="hint">
    Runs when started manually from the control panel.
  </p>
  <template v-else>
    <p v-if="!activeCustomTrigger" class="hint">
      This trigger type ({{ trigger.type }}) is not currently registered. Saved settings are
      preserved.
    </p>
    <p v-else-if="customFields.length === 0" class="hint">
      {{ activeCustomTrigger.about || "No additional settings for this trigger." }}
    </p>
    <template v-else>
      <div
        v-for="field in customFields"
        :key="field.key"
        class="setting"
        :class="{ 'is-missing': isFieldMissing(trigger, field) }"
      >
        <craft-field
          :label="field.label"
          :required="!field.optional && field.type !== 'checkbox'"
          :help-text="field.help || undefined"
        >
          <craft-switch
            v-if="field.type === 'checkbox'"
            slot="input"
            :checked="trigger.settings[field.key] === true"
            @change="trigger.settings[field.key] = ($event.target as HTMLInputElement).checked"
          />
          <select
            v-else-if="field.options || field.type === 'select'"
            slot="input"
            class="native"
            :value="stringSetting(trigger, field.key)"
            @change="trigger.settings[field.key] = ($event.target as HTMLSelectElement).value"
          >
            <option v-if="!(field.options ?? []).some((option) => option.value === '')" value="">
              —
            </option>
            <option v-for="option in field.options ?? []" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
          <input
            v-else-if="field.type === 'number'"
            slot="input"
            type="number"
            class="native-input"
            :value="stringSetting(trigger, field.key)"
            @input="setNumberSetting(field.key, ($event.target as HTMLInputElement).value)"
          />
          <craft-textarea
            v-else-if="field.type === 'textarea'"
            slot="input"
            :rows="3"
            :value.prop="stringSetting(trigger, field.key)"
            @input="trigger.settings[field.key] = ($event.target as HTMLTextAreaElement).value"
          />
          <craft-input
            v-else
            slot="input"
            :value.prop="stringSetting(trigger, field.key)"
            @input="trigger.settings[field.key] = ($event.target as HTMLInputElement).value"
          />
        </craft-field>
      </div>
    </template>
  </template>
  <craft-field label="Handle" help-text="Steps read this trigger's data by its handle.">
    <craft-input slot="input" v-model="trigger.handle" />
  </craft-field>
  <p v-if="handleError" class="problem">
    {{ handleError }}
  </p>
  <craft-button
    type="button"
    variant="danger"
    :disabled="!canRemove"
    @click="emit('remove', trigger.id)"
  >
    Remove trigger
  </craft-button>

  <craft-dialog
    class="filter-modal"
    :open.prop="filterModal !== null"
    :label="filterModal === 'sections' ? 'Select sections' : 'Select entry types'"
    close-on-outside-click
    @craft-hide="filterModal = null"
  >
    <div v-if="filterModal" class="modal-body">
      <input
        v-model="filterSearch"
        class="native-input modal-search"
        type="search"
        :placeholder="filterModal === 'sections' ? 'Search sections' : 'Search entry types'"
        :aria-label="filterModal === 'sections' ? 'Search sections' : 'Search entry types'"
      />
      <div class="checklist modal-list">
        <label v-if="filterModal === 'entryTypes'" class="choice">
          <input
            type="checkbox"
            :checked="draftFilterIds.length === 0"
            @change="clearDraftFilter($event)"
          />
          All entry types
        </label>
        <label v-for="option in modalOptions" :key="option.id" class="choice">
          <input
            type="checkbox"
            :checked="draftFilterIds.includes(option.id)"
            @change="toggleId(draftFilterIds, option.id)"
          />
          {{ option.name }}
        </label>
        <p v-if="modalOptions.length === 0" class="hint">No matches.</p>
      </div>
    </div>
    <div slot="footer" class="modal-footer">
      <craft-button type="button" class="modal-cancel" @click="filterModal = null">
        Cancel
      </craft-button>
      <craft-button type="button" variant="primary" class="modal-apply" @click="applyFilterModal">
        Done
      </craft-button>
    </div>
  </craft-dialog>
</template>

<style scoped>
.problem {
  margin: 0;
  padding: 0.5rem 0.6rem;
  font-size: 0.85rem;
  color: var(--c-color-danger-on-quiet);
  background: var(--c-color-danger-fill-quiet);
  border-radius: 6px;
}

.hint {
  color: var(--c-text-quiet);
}

.checklist {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.filter-summary {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.5rem;
}

.filter-summary .hint {
  margin: 0;
}

.filter-summary.is-missing {
  padding: 0.35rem 0.5rem;
  border-radius: 6px;
  border: 1px solid var(--c-color-warning-fill-loud);
}

.filter-summary.is-missing .hint {
  color: var(--c-color-warning-on-quiet);
}

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
}

.choice {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.9rem;
}

.native-input {
  padding: 0.4rem 0.5rem;
  background-color: var(--c-surface-raised);
  border: 1px solid var(--c-color-neutral-border-normal);
  border-radius: 6px;
}

.setting {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.setting.is-missing craft-input,
.setting.is-missing craft-textarea,
.setting.is-missing .native,
.setting.is-missing .native-input,
.native-input.is-missing,
craft-input.is-missing {
  border-radius: var(--c-radius-md);
  outline: 1.5px solid var(--c-color-warning-fill-loud);
}

.native {
  padding: 0.4rem 2rem 0.4rem 0.5rem;
  appearance: none;
  background-color: var(--c-surface-raised);
  background-image:
    linear-gradient(45deg, transparent 50%, currentColor 50%),
    linear-gradient(135deg, currentColor 50%, transparent 50%);
  background-position:
    calc(100% - 1.1rem) center,
    calc(100% - 0.8rem) center;
  background-size: 0.3rem 0.3rem;
  background-repeat: no-repeat;
}

.modal-body {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  min-width: 20rem;
}

.modal-search {
  width: 100%;
  box-sizing: border-box;
}

.modal-list {
  max-height: 8.5rem;
  overflow-y: auto;
}

.modal-footer {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
}
</style>
