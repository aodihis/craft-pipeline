<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { cacheTargets, delayUnits, isEntryWriteStep } from "../editor/catalog";
import {
  agentModelSummary,
  agentOutputSummary,
  agentSchemaKeys,
  aiImageFilenameSummary,
  aiImageVolumeSummary,
  aiProviderSummary,
  cacheTagsText,
  entrySaveSummary,
  entryWriteSection,
  entryWriteType,
  fieldHelpText,
  findFiltersSummary,
  findPipelineByRef,
  findScopeSummary,
  findUsersAdminSummary,
  hasSettingValue,
  httpAuthSummary,
  httpHeadersSummary,
  isClearCacheMissing,
  isDelayMissing,
  isFieldMissing,
  isFindEntriesLimitMissing,
  isFindUsersLimitMissing,
  isLoopStep,
  isTwigValue,
  mappedFieldHandles,
  parsePositiveInt,
  runPipelineInputText,
  selectedCacheTargets,
  stringSetting,
  updateUserGroupsSummary,
  updateUserNamesSummary,
  updateUserStatusSummary,
} from "../editor/graph";
import { findOptionByRef } from "../editor/utils";
import type {
  AiConfigOptions,
  EditorTarget,
  EntryTypeOption,
  Field,
  Option,
  PipelineOption,
  SectionOption,
  Step,
} from "../editor/types";

const props = withDefaults(
  defineProps<{
    step: Step;
    fields: Field[];
    serverError: string | null;
    handleError: string | null;
    loopError?: string | null;
    selfPipelineError?: string | null;
    brokenRefs: string[];
    loopPartnerHandle: string | null;
    canMoveUp: boolean;
    canMoveDown: boolean;
    sections: SectionOption[];
    entryTypes: EntryTypeOption[];
    sites?: Option[];
    authors: Option[];
    volumes: Option[];
    userGroups?: Option[];
    pipelines?: PipelineOption[];
    currentPipelineId?: number | null;
    hasUserTrigger?: boolean;
    ai: AiConfigOptions;
    aiImage: AiConfigOptions;
  }>(),
  {
    loopError: null,
    selfPipelineError: null,
    sites: () => [],
    userGroups: () => [],
    pipelines: () => [],
    currentPipelineId: null,
    hasUserTrigger: false,
  },
);

const emit = defineEmits<{
  openModal: [modal: "find" | "findUsers" | "entry" | "updateUser" | "agent" | "aiImage" | "http"];
  openEditor: [target: EditorTarget];
  setRunIf: [value: string];
  move: [direction: -1 | 1];
  duplicate: [];
  remove: [id: string];
}>();

/**
 * Returns the selected author option for a Create entry step, or null when unset.
 */
function entryAuthor(step: Step): Option | null {
  return findOptionByRef(props.authors, step.settings.authorId);
}

/**
 * Returns whether a Create entry step requires a title and does not have one yet.
 */
function isCreateEntryTitleMissing(step: Step): boolean {
  if (step.type !== "createEntry") {
    return false;
  }

  const type = entryWriteType(step, props.sections, props.entryTypes);

  return type !== null && type.hasTitleField !== false && !hasSettingValue(step, "title");
}

/**
 * Updates a numeric custom step field setting, storing a number when valid.
 */
function setNumberSetting(key: string, raw: string): void {
  const trimmed = raw.trim();

  if (trimmed === "") {
    delete props.step.settings[key];

    return;
  }

  const parsed = Number(trimmed);

  props.step.settings[key] = Number.isFinite(parsed) ? parsed : raw;
}

const delayMode = ref<"duration" | "until">("duration");
const runPipelineTwigMode = ref(false);
const runPipelineSiteTwigMode = ref(false);

const selectablePipelines = computed(() =>
  props.pipelines.filter((item) => item.id !== props.currentPipelineId),
);

const selectedTargetPipeline = computed(() =>
  findPipelineByRef(selectablePipelines.value, props.step.settings.pipeline),
);

watch(
  () => props.step.id,
  () => {
    delayMode.value = hasSettingValue(props.step, "until") ? "until" : "duration";
    runPipelineTwigMode.value =
      props.step.type === "runPipeline" &&
      hasSettingValue(props.step, "pipeline") &&
      (isTwigValue(props.step.settings.pipeline) ||
        findPipelineByRef(props.pipelines, props.step.settings.pipeline) === null);
    runPipelineSiteTwigMode.value =
      props.step.type === "runPipeline" && isTwigValue(props.step.settings.siteId);
  },
  { immediate: true },
);

/**
 * Toggles an allowlisted Craft cache target on a Clear cache step.
 */
function toggleCacheTarget(target: string): void {
  const current = selectedCacheTargets(props.step);

  const next = current.includes(target)
    ? current.filter((item) => item !== target)
    : [...current, target];

  if (next.length === 0) {
    delete props.step.settings.targets;

    return;
  }

  props.step.settings.targets = next;
}

/**
 * Updates an optional text setting on the selected step, deleting it when blank.
 */
function setOptionalSetting(key: string, raw: string): void {
  if (raw.trim() === "") {
    delete props.step.settings[key];

    return;
  }

  props.step.settings[key] = raw;
}

/**
 * Formats a target pipeline option label with disabled or missing-trigger hints.
 */
function pipelineOptionLabel(option: PipelineOption): string {
  const notes: string[] = [];

  if (!option.enabled) {
    notes.push("disabled");
  }

  if (option.manualTriggers.length === 0) {
    notes.push("no manual trigger");
  }

  return notes.length > 0 ? `${option.name} (${notes.join(", ")})` : option.name;
}

/**
 * Selects a target pipeline from the dropdown and clears incompatible trigger handles.
 */
function onRunPipelineSelect(raw: string): void {
  if (raw === "") {
    delete props.step.settings.pipeline;
    delete props.step.settings.triggerHandle;

    return;
  }

  const id = Number(raw);

  props.step.settings.pipeline = id;

  const target = selectablePipelines.value.find((item) => item.id === id);
  const currentTrigger = stringSetting(props.step, "triggerHandle");

  if (currentTrigger !== "" && !(target?.manualTriggers ?? []).includes(currentTrigger)) {
    delete props.step.settings.triggerHandle;
  }
}

/**
 * Switches the Run pipeline target input between dropdown selection and Twig expression mode.
 */
function toggleRunPipelineTwigMode(): void {
  runPipelineTwigMode.value = !runPipelineTwigMode.value;

  if (!runPipelineTwigMode.value && selectedTargetPipeline.value === null) {
    delete props.step.settings.pipeline;
  }
}

/**
 * Updates the optional site ID on a Run pipeline step.
 */
function setRunPipelineSite(raw: string): void {
  if (raw === "") {
    delete props.step.settings.siteId;

    return;
  }

  props.step.settings.siteId = Number(raw);
}

/**
 * Switches a Delay step between relative duration mode and ISO-8601 timestamp mode.
 */
function onDelayModeChange(mode: "duration" | "until"): void {
  delayMode.value = mode;

  if (mode === "until") {
    delete props.step.settings.amount;
    delete props.step.settings.unit;

    return;
  }

  delete props.step.settings.until;

  if (!hasSettingValue(props.step, "unit")) {
    props.step.settings.unit = "seconds";
  }
}

/**
 * Updates a Delay step's amount setting, storing positive integers as numbers.
 */
function setDelayAmount(raw: string): void {
  if (raw.trim() === "") {
    delete props.step.settings.amount;

    return;
  }

  props.step.settings.amount = parsePositiveInt(raw) ?? raw;
}
</script>

<template>
  <p v-if="serverError" class="problem">
    {{ serverError }}
  </p>
  <p v-if="loopError" class="problem">
    {{ loopError }}
  </p>
  <p v-if="selfPipelineError" class="problem">
    {{ selfPipelineError }}
  </p>
  <p v-for="handle in brokenRefs" :key="handle" class="problem">
    Reads {{ handle }}, which is not a trigger or earlier step.
  </p>
  <p v-if="step.type === 'loopEnd'" class="hint">
    Marks the end of the loop started by
    <code>{{ loopPartnerHandle ?? "loop_start" }}</code>. Steps between them run once per item.
  </p>

  <template v-if="step.type === 'clearCache'">
    <div class="setting" :class="{ 'is-missing': isClearCacheMissing(step) }">
      <craft-field
        label="Cache targets"
        help-text="Select at least one Craft cache target or provide custom tags below. Data cache is excluded to protect pipeline locks."
      >
        <div slot="input" class="checklist clear-cache-targets">
          <label v-for="target in cacheTargets" :key="target.value" class="choice">
            <input
              type="checkbox"
              :value="target.value"
              :checked="selectedCacheTargets(step).includes(target.value)"
              @change="toggleCacheTarget(target.value)"
            />
            {{ target.label }}
          </label>
        </div>
      </craft-field>
    </div>
    <div class="setting" :class="{ 'is-missing': isClearCacheMissing(step) }">
      <craft-field
        label="Custom cache tags (optional)"
        help-text="Comma- or newline-separated cache tags (max 50). Supports Twig."
      >
        <craft-textarea
          slot="input"
          class="clear-cache-tags-input"
          monospace
          :rows="3"
          :value.prop="cacheTagsText(step)"
          placeholder="e.g. entries, {{ entry_saved.data.entry.slug }}"
          @input="setOptionalSetting('tags', ($event.target as HTMLTextAreaElement).value)"
        />
      </craft-field>
      <div class="setting-actions">
        <button
          type="button"
          class="open-editor"
          @click="
            emit('openEditor', { key: 'tags', label: 'Custom cache tags', editor: 'template' })
          "
        >
          Open editor
        </button>
      </div>
    </div>
  </template>

  <template v-if="step.type === 'runPipeline'">
    <div class="setting" :class="{ 'is-missing': !hasSettingValue(step, 'pipeline') }">
      <craft-field
        label="Target pipeline"
        required
        help-text="Queued asynchronously with chain tracking and cycle protection."
      >
        <craft-input
          v-if="runPipelineTwigMode"
          slot="input"
          class="run-pipeline-twig-input"
          :value.prop="stringSetting(step, 'pipeline')"
          placeholder="Pipeline ID, UID, or {{ twig }}"
          @input="setOptionalSetting('pipeline', ($event.target as HTMLInputElement).value)"
        />
        <select
          v-else
          slot="input"
          class="native run-pipeline-select"
          :value="selectedTargetPipeline ? String(selectedTargetPipeline.id) : ''"
          @change="onRunPipelineSelect(($event.target as HTMLSelectElement).value)"
        >
          <option value="">Select a pipeline…</option>
          <option v-for="option in selectablePipelines" :key="option.id" :value="String(option.id)">
            {{ pipelineOptionLabel(option) }}
          </option>
        </select>
      </craft-field>
      <div class="setting-actions">
        <button
          type="button"
          class="open-editor run-pipeline-mode-toggle"
          @click="toggleRunPipelineTwigMode"
        >
          {{ runPipelineTwigMode ? "Choose from list" : "Use Twig expression" }}
        </button>
        <button
          v-if="runPipelineTwigMode"
          type="button"
          class="open-editor"
          @click="
            emit('openEditor', { key: 'pipeline', label: 'Target pipeline', editor: 'template' })
          "
        >
          Open editor
        </button>
      </div>
    </div>

    <div class="setting">
      <craft-field
        label="Manual trigger (optional)"
        help-text="Leave blank to use the target pipeline's first manual trigger."
      >
        <select
          v-if="
            !runPipelineTwigMode &&
            selectedTargetPipeline &&
            selectedTargetPipeline.manualTriggers.length > 0
          "
          slot="input"
          class="native run-pipeline-trigger-select"
          :value="stringSetting(step, 'triggerHandle')"
          @change="setOptionalSetting('triggerHandle', ($event.target as HTMLSelectElement).value)"
        >
          <option value="">Default ({{ selectedTargetPipeline.manualTriggers[0] }})</option>
          <option
            v-for="handle in selectedTargetPipeline.manualTriggers"
            :key="handle"
            :value="handle"
          >
            {{ handle }}
          </option>
        </select>
        <craft-input
          v-else-if="runPipelineTwigMode"
          slot="input"
          class="run-pipeline-trigger-input"
          :value.prop="stringSetting(step, 'triggerHandle')"
          placeholder="e.g. manual"
          @input="setOptionalSetting('triggerHandle', ($event.target as HTMLInputElement).value)"
        />
        <p v-else-if="selectedTargetPipeline" slot="input" class="hint">
          Selected pipeline has no manual trigger.
        </p>
        <p v-else slot="input" class="hint">Select a target pipeline first.</p>
      </craft-field>
    </div>

    <div class="setting">
      <craft-field
        label="Entry ID (optional)"
        help-text="Craft entry ID or Twig expression forwarded to the child run."
      >
        <craft-input
          slot="input"
          class="run-pipeline-entry-input"
          :value.prop="stringSetting(step, 'entryId')"
          placeholder="e.g. {{ entry_saved.data.entry.id }}"
          @input="setOptionalSetting('entryId', ($event.target as HTMLInputElement).value)"
        />
      </craft-field>
      <div class="setting-actions">
        <button
          type="button"
          class="open-editor"
          @click="emit('openEditor', { key: 'entryId', label: 'Entry ID', editor: 'template' })"
        >
          Open editor
        </button>
      </div>
    </div>

    <div v-if="sites.length > 0 || runPipelineSiteTwigMode" class="setting">
      <craft-field label="Site (optional)" help-text="Craft site forwarded to the child run.">
        <craft-input
          v-if="runPipelineSiteTwigMode"
          slot="input"
          class="run-pipeline-site-input"
          :value.prop="stringSetting(step, 'siteId')"
          @input="setOptionalSetting('siteId', ($event.target as HTMLInputElement).value)"
        />
        <select
          v-else
          slot="input"
          class="native run-pipeline-site-select"
          :value="stringSetting(step, 'siteId')"
          @change="setRunPipelineSite(($event.target as HTMLSelectElement).value)"
        >
          <option value="">Default site</option>
          <option v-for="site in sites" :key="site.id" :value="String(site.id)">
            {{ site.name }}
          </option>
        </select>
      </craft-field>
    </div>

    <div class="setting">
      <craft-field
        label="Input JSON (optional)"
        help-text="JSON object (supports Twig) passed as {{ <trigger_handle>.data.<key> }} in the child run."
      >
        <craft-textarea
          slot="input"
          class="run-pipeline-input-json"
          monospace
          :rows="3"
          :value.prop="runPipelineInputText(step)"
          placeholder='{"source": "{{ manual.type }}"}'
          @input="setOptionalSetting('input', ($event.target as HTMLTextAreaElement).value)"
        />
      </craft-field>
      <div class="setting-actions">
        <button
          type="button"
          class="open-editor"
          @click="emit('openEditor', { key: 'input', label: 'Input JSON', editor: 'template' })"
        >
          Open editor
        </button>
      </div>
    </div>
  </template>

  <template v-if="step.type === 'delay'">
    <div class="setting">
      <craft-field label="Wait mode">
        <select
          slot="input"
          class="native delay-mode-select"
          :value="delayMode"
          @change="
            onDelayModeChange(
              ($event.target as HTMLSelectElement).value === 'until' ? 'until' : 'duration',
            )
          "
        >
          <option value="duration">Wait for duration</option>
          <option value="until">Wait until timestamp</option>
        </select>
      </craft-field>
    </div>

    <template v-if="delayMode === 'duration'">
      <div class="setting" :class="{ 'is-missing': isDelayMissing(step) }">
        <craft-field
          label="Amount"
          required
          help-text="Positive integer or Twig expression resolving to one."
        >
          <craft-input
            slot="input"
            class="delay-amount-input"
            :value.prop="stringSetting(step, 'amount')"
            placeholder="e.g. 5"
            @input="setDelayAmount(($event.target as HTMLInputElement).value)"
          />
        </craft-field>
        <div class="setting-actions">
          <button
            type="button"
            class="open-editor"
            @click="emit('openEditor', { key: 'amount', label: 'Amount', editor: 'template' })"
          >
            Open editor
          </button>
        </div>
      </div>

      <div class="setting">
        <craft-field label="Unit">
          <select
            slot="input"
            class="native delay-unit-select"
            :value="stringSetting(step, 'unit') || 'seconds'"
            @change="step.settings.unit = ($event.target as HTMLSelectElement).value"
          >
            <option v-for="option in delayUnits" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
        </craft-field>
      </div>
    </template>

    <div v-else class="setting" :class="{ 'is-missing': isDelayMissing(step) }">
      <craft-field
        label="Until (ISO-8601)"
        required
        help-text="Future ISO-8601 timestamp (e.g. 2026-12-31T09:00:00Z). Supports Twig."
      >
        <craft-input
          slot="input"
          class="delay-until-input"
          :value.prop="stringSetting(step, 'until')"
          placeholder="2026-12-31T09:00:00Z"
          @input="setOptionalSetting('until', ($event.target as HTMLInputElement).value)"
        />
      </craft-field>
      <div class="setting-actions">
        <button
          type="button"
          class="open-editor"
          @click="emit('openEditor', { key: 'until', label: 'Until', editor: 'template' })"
        >
          Open editor
        </button>
      </div>
    </div>
  </template>

  <template v-if="step.type === 'findEntries'">
    <dl class="entry-summary">
      <div class="entry-summary-row" :class="{ 'is-missing': isFindEntriesLimitMissing(step) }">
        <dt>Limit</dt>
        <dd>
          <template v-if="stringSetting(step, 'limit') !== ''">
            {{ stringSetting(step, "limit") }}
          </template>
          <span v-else class="hint">Not set</span>
        </dd>
      </div>
      <div class="entry-summary-row">
        <dt>Sections</dt>
        <dd>
          {{
            findScopeSummary(
              sections,
              step.settings.sections,
              step.settings.section,
              "All sections",
            )
          }}
        </dd>
      </div>
      <div class="entry-summary-row">
        <dt>Entry types</dt>
        <dd>
          {{
            findScopeSummary(
              entryTypes,
              step.settings.entryTypes,
              step.settings.entryType,
              "All entry types",
            )
          }}
        </dd>
      </div>
      <div class="entry-summary-row">
        <dt>Status</dt>
        <dd>{{ stringSetting(step, "status") || "Live" }}</dd>
      </div>
      <div class="entry-summary-row">
        <dt>Filters</dt>
        <dd>{{ findFiltersSummary(step) }}</dd>
      </div>
    </dl>
    <craft-button
      type="button"
      variant="primary"
      class="configure-find-entries"
      @click="emit('openModal', 'find')"
    >
      Configure
    </craft-button>
  </template>

  <template v-if="step.type === 'findUsers'">
    <dl class="entry-summary">
      <div class="entry-summary-row" :class="{ 'is-missing': isFindUsersLimitMissing(step) }">
        <dt>Limit</dt>
        <dd>
          <template v-if="stringSetting(step, 'limit') !== ''">
            {{ stringSetting(step, "limit") }}
          </template>
          <span v-else class="hint">Not set</span>
        </dd>
      </div>
      <div class="entry-summary-row">
        <dt>User groups</dt>
        <dd>
          {{
            findScopeSummary(userGroups, step.settings.groups, step.settings.group, "All groups")
          }}
        </dd>
      </div>
      <div class="entry-summary-row">
        <dt>Status</dt>
        <dd>{{ stringSetting(step, "status") || "Active" }}</dd>
      </div>
      <div class="entry-summary-row">
        <dt>Admin</dt>
        <dd>{{ findUsersAdminSummary(step) }}</dd>
      </div>
      <div class="entry-summary-row">
        <dt>Filters</dt>
        <dd>{{ findFiltersSummary(step) }}</dd>
      </div>
    </dl>
    <craft-button
      type="button"
      variant="primary"
      class="configure-find-users"
      @click="emit('openModal', 'findUsers')"
    >
      Configure
    </craft-button>
  </template>

  <template v-if="step.type === 'updateUser'">
    <dl class="entry-summary">
      <div
        class="entry-summary-row"
        :class="{ 'is-missing': !hasUserTrigger && !hasSettingValue(step, 'user') }"
      >
        <dt>User ID</dt>
        <dd>
          <template v-if="stringSetting(step, 'user').trim() !== ''">
            {{ stringSetting(step, "user") }}
          </template>
          <span v-else class="hint">{{ hasUserTrigger ? "Triggering user" : "Not set" }}</span>
        </dd>
      </div>
      <div class="entry-summary-row">
        <dt>Names</dt>
        <dd>{{ updateUserNamesSummary(step) }}</dd>
      </div>
      <div class="entry-summary-row">
        <dt>User groups</dt>
        <dd>{{ updateUserGroupsSummary(step, userGroups) }}</dd>
      </div>
      <div class="entry-summary-row">
        <dt>Status</dt>
        <dd>{{ updateUserStatusSummary(step) }}</dd>
      </div>
      <div class="entry-summary-row">
        <dt>Fields</dt>
        <dd>
          <div v-if="mappedFieldHandles(step).length > 0" class="chips">
            <craft-badge v-for="handle in mappedFieldHandles(step)" :key="handle">
              {{ handle }}
            </craft-badge>
          </div>
          <span v-else class="hint">None mapped</span>
        </dd>
      </div>
    </dl>
    <craft-button
      type="button"
      variant="primary"
      class="configure-update-user"
      @click="emit('openModal', 'updateUser')"
    >
      Configure
    </craft-button>
  </template>

  <template v-if="isEntryWriteStep(step)">
    <dl class="entry-summary">
      <div
        v-if="step.type === 'updateEntry'"
        class="entry-summary-row"
        :class="{ 'is-missing': !hasSettingValue(step, 'entry') }"
      >
        <dt>Entry ID</dt>
        <dd>
          <template v-if="stringSetting(step, 'entry').trim() !== ''">
            {{ stringSetting(step, "entry") }}
          </template>
          <span v-else class="hint">Not set</span>
        </dd>
      </div>
      <div
        class="entry-summary-row"
        :class="{
          'is-missing':
            step.type === 'createEntry' &&
            (!entryWriteSection(step, sections) || !entryWriteType(step, sections, entryTypes)),
        }"
      >
        <dt>Destination</dt>
        <dd>
          <template
            v-if="entryWriteSection(step, sections) && entryWriteType(step, sections, entryTypes)"
          >
            {{ entryWriteSection(step, sections)?.name }} →
            {{ entryWriteType(step, sections, entryTypes)?.name }}
          </template>
          <span v-else class="hint">Not configured</span>
        </dd>
      </div>
      <div v-if="step.type === 'createEntry'" class="entry-summary-row">
        <dt>Author</dt>
        <dd>
          {{ entryAuthor(step)?.name ?? "None" }}
        </dd>
      </div>
      <div class="entry-summary-row">
        <dt>Save</dt>
        <dd>{{ entrySaveSummary(step) }}</dd>
      </div>
      <div
        v-if="stringSetting(step, 'title') || isCreateEntryTitleMissing(step)"
        class="entry-summary-row"
        :class="{ 'is-missing': isCreateEntryTitleMissing(step) }"
      >
        <dt>Title</dt>
        <dd>
          <template v-if="stringSetting(step, 'title')">
            {{ stringSetting(step, "title") }}
          </template>
          <span v-else class="hint">Not set</span>
        </dd>
      </div>
      <div class="entry-summary-row">
        <dt>Fields</dt>
        <dd>
          <div v-if="mappedFieldHandles(step).length > 0" class="chips">
            <craft-badge v-for="handle in mappedFieldHandles(step)" :key="handle">
              {{ handle }}
            </craft-badge>
          </div>
          <span v-else class="hint">None mapped</span>
        </dd>
      </div>
    </dl>
    <craft-button
      type="button"
      variant="primary"
      class="configure-entry-step"
      @click="emit('openModal', 'entry')"
    >
      Configure
    </craft-button>
  </template>

  <template v-if="step.type === 'agent'">
    <dl class="entry-summary">
      <div class="entry-summary-row">
        <dt>Provider</dt>
        <dd>{{ aiProviderSummary(step, ai) }}</dd>
      </div>
      <div class="entry-summary-row">
        <dt>Model</dt>
        <dd>{{ agentModelSummary(step, ai) }}</dd>
      </div>
      <div class="entry-summary-row">
        <dt>Output</dt>
        <dd>{{ agentOutputSummary(step) }}</dd>
      </div>
      <div class="entry-summary-row" :class="{ 'is-missing': !hasSettingValue(step, 'prompt') }">
        <dt>Prompt</dt>
        <dd>
          <template v-if="stringSetting(step, 'prompt').trim() !== ''">
            {{ stringSetting(step, "prompt") }}
          </template>
          <span v-else class="hint">Not set</span>
        </dd>
      </div>
    </dl>
    <craft-button
      type="button"
      variant="primary"
      class="configure-agent-step"
      @click="emit('openModal', 'agent')"
    >
      Configure
    </craft-button>
  </template>

  <template v-if="step.type === 'aiImage'">
    <dl class="entry-summary">
      <div class="entry-summary-row">
        <dt>Provider</dt>
        <dd>{{ aiProviderSummary(step, aiImage) }}</dd>
      </div>
      <div class="entry-summary-row" :class="{ 'is-missing': !hasSettingValue(step, 'volume') }">
        <dt>Volume</dt>
        <dd>
          <template v-if="aiImageVolumeSummary(step, volumes) !== ''">
            {{ aiImageVolumeSummary(step, volumes) }}
          </template>
          <span v-else class="hint">Not set</span>
        </dd>
      </div>
      <div class="entry-summary-row">
        <dt>Folder</dt>
        <dd>
          <template v-if="stringSetting(step, 'folder').trim() !== ''">
            {{ stringSetting(step, "folder") }}
          </template>
          <span v-else class="hint">Volume root</span>
        </dd>
      </div>
      <div class="entry-summary-row">
        <dt>Filename</dt>
        <dd>{{ aiImageFilenameSummary(step) }}</dd>
      </div>
      <div class="entry-summary-row" :class="{ 'is-missing': !hasSettingValue(step, 'prompt') }">
        <dt>Prompt</dt>
        <dd>
          <template v-if="stringSetting(step, 'prompt').trim() !== ''">
            {{ stringSetting(step, "prompt") }}
          </template>
          <span v-else class="hint">Not set</span>
        </dd>
      </div>
    </dl>
    <craft-button
      type="button"
      variant="primary"
      class="configure-ai-image-step"
      @click="emit('openModal', 'aiImage')"
    >
      Configure
    </craft-button>
  </template>

  <template v-if="step.type === 'httpRequest'">
    <dl class="entry-summary">
      <div class="entry-summary-row">
        <dt>Method</dt>
        <dd>{{ stringSetting(step, "method").toUpperCase() || "GET" }}</dd>
      </div>
      <div class="entry-summary-row" :class="{ 'is-missing': !hasSettingValue(step, 'url') }">
        <dt>URL</dt>
        <dd>
          <template v-if="stringSetting(step, 'url').trim() !== ''">
            {{ stringSetting(step, "url") }}
          </template>
          <span v-else class="hint">Not set</span>
        </dd>
      </div>
      <div class="entry-summary-row">
        <dt>Auth</dt>
        <dd>{{ httpAuthSummary(step) }}</dd>
      </div>
      <div class="entry-summary-row">
        <dt>Headers</dt>
        <dd>{{ httpHeadersSummary(step) }}</dd>
      </div>
      <div class="entry-summary-row">
        <dt>Response</dt>
        <dd>
          <template v-if="agentSchemaKeys(step.settings.responseSchema).length > 0">
            Schema ({{ agentSchemaKeys(step.settings.responseSchema).length }}
            {{ agentSchemaKeys(step.settings.responseSchema).length === 1 ? "field" : "fields" }})
          </template>
          <template v-else>Default</template>
        </dd>
      </div>
    </dl>
    <craft-button
      type="button"
      variant="primary"
      class="configure-http-step"
      @click="emit('openModal', 'http')"
    >
      Configure
    </craft-button>
  </template>

  <div
    v-for="field in fields"
    :key="field.key"
    class="setting"
    :class="{ 'is-missing': isFieldMissing(step, field) }"
  >
    <craft-field
      :label="field.label"
      :required="!field.optional && field.type !== 'checkbox'"
      :help-text="fieldHelpText(field)"
    >
      <craft-switch
        v-if="field.type === 'checkbox'"
        slot="input"
        :checked="step.settings[field.key] === true"
        @change="step.settings[field.key] = ($event.target as HTMLInputElement).checked"
      />
      <select
        v-else-if="field.options || field.type === 'select'"
        slot="input"
        class="native"
        :value="
          stringSetting(step, field.key) ||
          (field.optional ? (field.options?.[0]?.value ?? '') : '')
        "
        @change="step.settings[field.key] = ($event.target as HTMLSelectElement).value"
      >
        <option
          v-if="!field.optional && !(field.options ?? []).some((option) => option.value === '')"
          value=""
        >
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
        :value="stringSetting(step, field.key)"
        @input="setNumberSetting(field.key, ($event.target as HTMLInputElement).value)"
      />
      <craft-textarea
        v-else-if="field.editor || field.type === 'textarea'"
        slot="input"
        :monospace="Boolean(field.editor)"
        :rows="3"
        :value.prop="stringSetting(step, field.key)"
        @input="step.settings[field.key] = ($event.target as HTMLTextAreaElement).value"
      />
      <craft-input
        v-else
        slot="input"
        :value.prop="stringSetting(step, field.key)"
        @input="step.settings[field.key] = ($event.target as HTMLInputElement).value"
      />
    </craft-field>
    <div v-if="field.editor" class="setting-actions">
      <button
        type="button"
        class="open-editor"
        @click="
          emit('openEditor', {
            key: field.key,
            label: field.label,
            editor: field.editor,
          })
        "
      >
        Open editor
      </button>
    </div>
  </div>

  <div v-if="step.type !== 'loopEnd' && step.type !== 'continueIf'" class="setting">
    <craft-field
      label="Run if (optional)"
      help-text="Sandboxed Twig condition. Leave blank to always run; when false, this step is skipped and later steps continue."
    >
      <craft-input
        slot="input"
        class="run-if-input"
        :value.prop="stringSetting(step, 'runIf')"
        placeholder="e.g. entry_saved.data.entry.status == 'live'"
        @input="emit('setRunIf', ($event.target as HTMLInputElement).value)"
      />
    </craft-field>
    <div class="setting-actions">
      <button
        type="button"
        class="open-editor"
        @click="
          emit('openEditor', {
            key: 'runIf',
            label: 'Run if',
            editor: 'expression',
          })
        "
      >
        Open editor
      </button>
    </div>
  </div>

  <craft-field label="Handle" help-text="Later steps read this step's output by its handle.">
    <craft-input slot="input" v-model="step.handle" />
  </craft-field>
  <p v-if="handleError" class="problem">{{ handleError }}</p>
  <div class="move">
    <craft-button type="button" :disabled="!canMoveUp" @click="emit('move', -1)">
      <craft-icon name="arrow-up" /> Move up
    </craft-button>
    <craft-button type="button" :disabled="!canMoveDown" @click="emit('move', 1)">
      <craft-icon name="arrow-down" /> Move down
    </craft-button>
  </div>
  <craft-button v-if="!isLoopStep(step.type)" type="button" @click="emit('duplicate')">
    <craft-icon name="copy" /> Duplicate
  </craft-button>
  <craft-button type="button" variant="danger" @click="emit('remove', step.id)">
    {{ isLoopStep(step.type) ? "Remove loop" : "Remove step" }}
  </craft-button>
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

.entry-summary {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  margin: 0;
  padding: 0.75rem;
  background: var(--c-surface-sunken);
  border-radius: 6px;
}

.entry-summary-row {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
}

.entry-summary-row dt {
  font-size: 0.7rem;
  font-weight: 600;
  color: var(--c-text-quiet);
  text-transform: uppercase;
}

.entry-summary-row dd {
  margin: 0;
  font-size: 0.85rem;
  word-break: break-word;
}

.entry-summary-row.is-missing {
  padding: 0.35rem 0.5rem;
  border-radius: 6px;
  border: 1px solid var(--c-color-warning-fill-loud);
}

.entry-summary-row.is-missing .hint {
  color: var(--c-color-warning-on-quiet);
}

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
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
.setting.is-missing .checklist {
  border-radius: var(--c-radius-md);
  outline: 1.5px solid var(--c-color-warning-fill-loud);
}

.checklist {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  padding: 0.25rem;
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

.setting-actions {
  display: flex;
  gap: 0.75rem;
  align-items: center;
}

.open-editor {
  align-self: flex-start;
  padding: 0;
  font-size: 0.8rem;
  color: var(--c-color-accent-on-quiet);
  background: none;
  border: 0;
  cursor: pointer;
}

.move {
  display: flex;
  gap: 0.5rem;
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
</style>
