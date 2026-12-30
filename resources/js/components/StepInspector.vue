<script setup lang="ts">
import { isEntryWriteStep } from "../editor/catalog";
import {
  agentModelSummary,
  agentOutputSummary,
  agentSchemaKeys,
  aiImageFilenameSummary,
  aiImageVolumeSummary,
  aiProviderSummary,
  entrySaveSummary,
  entryWriteSection,
  entryWriteType,
  fieldHelpText,
  findFiltersSummary,
  findScopeSummary,
  findUsersAdminSummary,
  hasSettingValue,
  httpAuthSummary,
  httpHeadersSummary,
  isFieldMissing,
  isFindEntriesLimitMissing,
  isFindUsersLimitMissing,
  isLoopStep,
  mappedFieldHandles,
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
  SectionOption,
  Step,
} from "../editor/types";

const props = withDefaults(
  defineProps<{
    step: Step;
    fields: Field[];
    serverError: string | null;
    handleError: string | null;
    brokenRefs: string[];
    loopPartnerHandle: string | null;
    canMoveUp: boolean;
    canMoveDown: boolean;
    sections: SectionOption[];
    entryTypes: EntryTypeOption[];
    authors: Option[];
    volumes: Option[];
    userGroups?: Option[];
    hasUserTrigger?: boolean;
    ai: AiConfigOptions;
    aiImage: AiConfigOptions;
  }>(),
  {
    userGroups: () => [],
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
</script>

<template>
  <p v-if="serverError" class="problem">
    {{ serverError }}
  </p>
  <p v-for="handle in brokenRefs" :key="handle" class="problem">
    Reads {{ handle }}, which is not a trigger or earlier step.
  </p>
  <p v-if="step.type === 'loopEnd'" class="hint">
    Marks the end of the loop started by
    <code>{{ loopPartnerHandle ?? "loop_start" }}</code>. Steps between them run once per item.
  </p>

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
.setting.is-missing .native-input {
  border-radius: var(--c-radius-md);
  outline: 1.5px solid var(--c-color-warning-fill-loud);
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
