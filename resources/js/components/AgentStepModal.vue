<script setup lang="ts">
import { computed, ref, watch } from "vue";
import type { DataGroup } from "./EntryStepModal.vue";

export interface AiModelOption {
  value: string;
  hint: string;
}

export interface AiProviderOption {
  handle: string;
  driver: string | null;
  missingKey: boolean;
  models: AiModelOption[];
}

export interface AiConfigOptions {
  defaultProvider: string | null;
  defaultModel: string | null;
  providers: AiProviderOption[];
}

const props = defineProps<{
  open: boolean;
  handle: string;
  settings: Record<string, unknown>;
  ai: AiConfigOptions;
  dataGroups: DataGroup[];
}>();

const emit = defineEmits<{
  close: [];
  apply: [settings: Record<string, unknown>];
}>();

const exampleSchema = JSON.stringify(
  {
    type: "object",
    properties: {
      summary: { type: "string", description: "Short summary" },
      tags: { type: "array", items: { type: "string" } },
      author: {
        type: "object",
        properties: {
          name: { type: "string" },
          role: { type: "string" },
        },
        required: ["name"],
      },
    },
    required: ["summary", "tags"],
  },
  null,
  2,
);

const tab = ref<"prompt" | "model" | "output">("prompt");
const activeTextField = ref<"prompt" | "instructions" | "attachments">("prompt");
const modelOpen = ref(false);

const draftPrompt = ref("");
const draftInstructions = ref("");
const draftAttachments = ref("");
const draftProvider = ref("");
const draftModel = ref("");
const draftOutputFormat = ref<"text" | "json">("text");
const draftSchemaJson = ref("");

const effectiveProviderHandle = computed(() =>
  draftProvider.value !== "" ? draftProvider.value : (props.ai.defaultProvider ?? ""),
);

const selectedProviderOption = computed(
  () =>
    props.ai.providers.find((provider) => provider.handle === effectiveProviderHandle.value) ??
    null,
);

const availableModels = computed<AiModelOption[]>(() => selectedProviderOption.value?.models ?? []);

const filteredModels = computed<AiModelOption[]>(() => {
  const query = draftModel.value.trim().toLowerCase();

  if (query === "" || availableModels.value.some((model) => model.value.toLowerCase() === query)) {
    return availableModels.value;
  }

  return availableModels.value.filter(
    (model) =>
      model.value.toLowerCase().includes(query) || model.hint.toLowerCase().includes(query),
  );
});

const defaultProviderLabel = computed(() =>
  props.ai.defaultProvider
    ? `Use Craft default (${props.ai.defaultProvider})`
    : "Use Craft default",
);

const modelPlaceholder = computed(() => {
  if (draftProvider.value === "" && props.ai.defaultModel) {
    return `Craft default (${props.ai.defaultModel})`;
  }

  return "Provider default";
});

const parsedSchema = computed<{ value: Record<string, unknown> | null; error: string | null }>(
  () => {
    const raw = draftSchemaJson.value.trim();

    if (raw === "") {
      return { value: null, error: null };
    }

    try {
      const parsed: unknown = JSON.parse(raw);

      if (!parsed || typeof parsed !== "object" || Array.isArray(parsed)) {
        return { value: null, error: "Schema must be a JSON object." };
      }

      return { value: parsed as Record<string, unknown>, error: null };
    } catch {
      return { value: null, error: "Invalid JSON syntax." };
    }
  },
);

const namedSchemaFields = computed<string[]>(() => {
  const schema = parsedSchema.value.value;

  if (!schema) {
    return [];
  }

  const properties = schema.properties;

  if (properties && typeof properties === "object" && !Array.isArray(properties)) {
    return Object.keys(properties);
  }

  return Object.keys(schema);
});

const canApply = computed(
  () => draftOutputFormat.value !== "json" || parsedSchema.value.error === null,
);

/**
 * Formats a provider option label with driver and missing-key hints.
 */
function providerLabel(provider: AiProviderOption): string {
  const hints: string[] = [];

  if (provider.driver && provider.driver !== provider.handle) {
    hints.push(provider.driver);
  }

  if (provider.missingKey) {
    hints.push("No API key");
  }

  return hints.length > 0 ? `${provider.handle} (${hints.join(" · ")})` : provider.handle;
}

/**
 * Formats a saved schema object as pretty JSON for editing.
 */
function formatSavedSchema(raw: unknown): string {
  if (!raw || typeof raw !== "object" || Array.isArray(raw) || Object.keys(raw).length === 0) {
    return "";
  }

  return JSON.stringify(raw, null, 2);
}

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) {
      return;
    }

    tab.value = "prompt";
    activeTextField.value = "prompt";
    modelOpen.value = false;
    draftPrompt.value = typeof props.settings.prompt === "string" ? props.settings.prompt : "";
    draftInstructions.value =
      typeof props.settings.instructions === "string" ? props.settings.instructions : "";

    const rawAttachments = props.settings.attachments;

    if (typeof rawAttachments === "string") {
      draftAttachments.value = rawAttachments;
    } else if (Array.isArray(rawAttachments)) {
      draftAttachments.value = rawAttachments.join(", ");
    } else {
      draftAttachments.value = "";
    }

    draftProvider.value =
      typeof props.settings.provider === "string" ? props.settings.provider : "";
    draftModel.value = typeof props.settings.model === "string" ? props.settings.model : "";

    const formatted = formatSavedSchema(props.settings.schema);

    draftSchemaJson.value = formatted;
    draftOutputFormat.value =
      props.settings.outputFormat === "json" || formatted !== "" ? "json" : "text";
  },
  { immediate: true },
);

watch(tab, () => {
  modelOpen.value = false;
});

/**
 * Updates the selected provider and clears the model override so mismatched models aren't kept.
 */
function onProviderChange(event: Event): void {
  draftProvider.value = (event.target as HTMLSelectElement).value;
  draftModel.value = "";
  modelOpen.value = false;
}

/**
 * Selects a model from the dropdown and closes it.
 */
function selectModel(value: string): void {
  draftModel.value = value;
  modelOpen.value = false;
}

/**
 * Appends a Twig variable token into the active prompt or instructions textarea.
 */
function insertToken(path: string): void {
  const token = `{{ ${path} }}`;

  if (activeTextField.value === "instructions") {
    draftInstructions.value = `${draftInstructions.value}${token}`;
  } else if (activeTextField.value === "attachments") {
    draftAttachments.value = `${draftAttachments.value}${token}`;
  } else {
    draftPrompt.value = `${draftPrompt.value}${token}`;
  }
}

/**
 * Fills the JSON schema textarea with a starter nested JSON Schema example.
 */
function insertExampleSchema(): void {
  draftSchemaJson.value = exampleSchema;
}

/**
 * Commits the modal's draft agent settings back to the step.
 */
function apply(): void {
  if (!canApply.value) {
    return;
  }

  const next: Record<string, unknown> = {};

  if (draftPrompt.value.trim() !== "") {
    next.prompt = draftPrompt.value;
  }

  if (draftInstructions.value.trim() !== "") {
    next.instructions = draftInstructions.value;
  }

  if (draftAttachments.value.trim() !== "") {
    next.attachments = draftAttachments.value.trim();
  }

  if (draftProvider.value.trim() !== "") {
    next.provider = draftProvider.value.trim();
  }

  if (draftModel.value.trim() !== "") {
    next.model = draftModel.value.trim();
  }

  if (draftOutputFormat.value === "json") {
    next.outputFormat = "json";

    if (parsedSchema.value.value && Object.keys(parsedSchema.value.value).length > 0) {
      next.schema = parsedSchema.value.value;
    }
  }

  emit("apply", next);
}
</script>

<template>
  <craft-dialog
    class="agent-step-modal"
    :open.prop="open"
    label="Configure AI text"
    close-on-outside-click
    @craft-hide="emit('close')"
  >
    <div v-if="open" class="agent-modal-body">
      <div class="modal-tabs" role="tablist">
        <button
          type="button"
          role="tab"
          class="modal-tab"
          :class="{ active: tab === 'prompt' }"
          :aria-selected="tab === 'prompt'"
          @click="tab = 'prompt'"
        >
          Prompt
        </button>
        <button
          type="button"
          role="tab"
          class="modal-tab"
          :class="{ active: tab === 'model' }"
          :aria-selected="tab === 'model'"
          @click="tab = 'model'"
        >
          Model
        </button>
        <button
          type="button"
          role="tab"
          class="modal-tab"
          :class="{ active: tab === 'output' }"
          :aria-selected="tab === 'output'"
          @click="tab = 'output'"
        >
          Output
        </button>
      </div>

      <div v-if="tab === 'prompt'" class="pane">
        <label class="field-label">
          <span>Prompt <span class="required">*</span></span>
          <textarea
            v-model="draftPrompt"
            class="native-input code-input agent-prompt-input"
            :class="{ 'is-missing': draftPrompt.trim() === '' }"
            rows="6"
            spellcheck="false"
            placeholder="Summarize this entry: {{ entry_saved.data.entry.title }}"
            @focus="activeTextField = 'prompt'"
          />
        </label>

        <label class="field-label">
          <span>Instructions (optional)</span>
          <textarea
            v-model="draftInstructions"
            class="native-input code-input agent-instructions-input"
            rows="3"
            spellcheck="false"
            placeholder="You are a concise editorial assistant."
            @focus="activeTextField = 'instructions'"
          />
        </label>

        <label class="field-label">
          <span>Attachments — asset IDs (optional)</span>
          <input
            v-model="draftAttachments"
            type="text"
            class="native-input code-input agent-attachments-input"
            spellcheck="false"
            placeholder="e.g. {{ asset_saved.data.asset.id }}"
            @focus="activeTextField = 'attachments'"
          />
        </label>

        <div class="mapping-data">
          <p class="group">Available data</p>
          <p class="hint small-hint">
            Click a variable to insert it into
            {{
              activeTextField === "instructions"
                ? "Instructions"
                : activeTextField === "attachments"
                  ? "Attachments"
                  : "Prompt"
            }}.
          </p>
          <div v-for="group in dataGroups" :key="group.label" class="mapping-data-group">
            <p class="mapping-data-label">{{ group.label }}</p>
            <div class="tokens">
              <button
                v-for="path in group.paths"
                :key="path"
                type="button"
                class="token agent-data-token"
                @click="insertToken(path)"
              >
                {{ `\{\{ ${path} \}\}` }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <div v-else-if="tab === 'model'" class="pane">
        <label class="field-label">
          <span>Provider</span>
          <select
            class="native full-input agent-provider-select"
            :value="draftProvider"
            @change="onProviderChange"
          >
            <option value="">{{ defaultProviderLabel }}</option>
            <option
              v-if="draftProvider !== '' && !ai.providers.some((p) => p.handle === draftProvider)"
              :value="draftProvider"
            >
              {{ draftProvider }}
            </option>
            <option
              v-for="provider in ai.providers"
              :key="provider.handle"
              :value="provider.handle"
            >
              {{ providerLabel(provider) }}
            </option>
          </select>
        </label>

        <p v-if="selectedProviderOption?.missingKey" class="warning-note">
          This provider has no API key configured in <code>config/ai.php</code>.
        </p>

        <p v-if="ai.providers.length === 0" class="hint small-hint">
          No text AI providers found in Craft's <code>config/ai.php</code>.
        </p>

        <div class="model-dropdown">
          <label class="field-label">
            <span>Model</span>
            <div class="combobox-wrap">
              <input
                v-model="draftModel"
                class="native-input full-input agent-model-input"
                type="text"
                role="combobox"
                :aria-expanded="modelOpen"
                :placeholder="modelPlaceholder"
                @focus="modelOpen = true"
                @keydown.esc.stop="modelOpen = false"
              />
              <button
                type="button"
                class="combobox-toggle"
                aria-label="Toggle models"
                @click="modelOpen = !modelOpen"
              >
                ▾
              </button>
            </div>
          </label>

          <div v-if="modelOpen" class="dropdown-panel" @keydown.esc.stop="modelOpen = false">
            <div class="dropdown-options">
              <button
                type="button"
                class="dropdown-option model-clear"
                :class="{ selected: draftModel === '' }"
                @click="selectModel('')"
              >
                <span>{{ modelPlaceholder }}</span>
              </button>
              <button
                v-for="model in filteredModels"
                :key="model.value"
                type="button"
                class="dropdown-option model-suggestion"
                :class="{ selected: draftModel === model.value }"
                @click="selectModel(model.value)"
              >
                <span>{{ model.value }}</span>
                <span class="option-hint">{{ model.hint }}</span>
              </button>
              <p v-if="availableModels.length === 0" class="hint small-hint dropdown-empty">
                No preset models for this provider. Type any model ID above.
              </p>
            </div>
          </div>
        </div>
      </div>

      <div v-else class="pane">
        <div class="format-row">
          <p class="setup-label">Response format</p>
          <div class="mode-switch">
            <button
              type="button"
              class="mode-btn format-text-btn"
              :class="{ active: draftOutputFormat === 'text' }"
              @click="draftOutputFormat = 'text'"
            >
              Text
            </button>
            <button
              type="button"
              class="mode-btn format-json-btn"
              :class="{ active: draftOutputFormat === 'json' }"
              @click="draftOutputFormat = 'json'"
            >
              JSON
            </button>
          </div>
        </div>

        <p v-if="draftOutputFormat === 'text'" class="hint small-hint">
          Later steps read the full response as <code>{{ handle }}.data.text</code>.
        </p>

        <template v-else>
          <p v-if="namedSchemaFields.length === 0" class="hint small-hint">
            Free-form JSON: later steps read <code>{{ handle }}.data.json</code> (parsed data) or
            <code>{{ handle }}.data.text</code> (raw JSON). Paste a JSON Schema below for strict
            structured output.
          </p>
          <p v-else class="hint small-hint">
            Structured JSON: later steps read
            <code>{{ handle }}.data.{{ namedSchemaFields[0] }}</code> (each declared property) or
            <code>{{ handle }}.data.text</code> (raw JSON).
          </p>

          <div class="schema-section">
            <div class="schema-header">
              <p class="setup-label">JSON schema (optional)</p>
              <craft-button
                type="button"
                class="insert-example-schema"
                @click="insertExampleSchema"
              >
                Insert example
              </craft-button>
            </div>
            <textarea
              v-model="draftSchemaJson"
              class="native-input code-input agent-schema-input"
              rows="10"
              spellcheck="false"
              placeholder='{ "type": "object", "properties": { "summary": { "type": "string" } }, "required": ["summary"] }'
            />
            <p v-if="parsedSchema.error" class="schema-error">{{ parsedSchema.error }}</p>
            <p v-else class="hint small-hint">
              Paste a JSON Schema object (supports nested objects and arrays), or leave blank for
              free-form JSON.
            </p>
          </div>
        </template>
      </div>
    </div>

    <div slot="footer" class="modal-footer">
      <craft-button type="button" class="agent-modal-cancel" @click="emit('close')">
        Cancel
      </craft-button>
      <craft-button
        type="button"
        variant="primary"
        class="agent-modal-apply"
        :disabled="!canApply"
        @click="apply"
      >
        Done
      </craft-button>
    </div>
  </craft-dialog>
</template>

<style scoped>
.agent-step-modal {
  --c-dialog-inline-size: min(94vw, 54rem);
  --c-dialog-max-inline-size: min(94vw, 54rem);
}

.agent-modal-body {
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

.pane {
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
  gap: 0.9rem;
  height: min(60vh, 28rem);
  overflow-y: auto;
  padding: 0.35rem 0.5rem;
}

.field-label {
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
  font-size: 0.85rem;
  font-weight: 500;
}

.setup-label {
  margin: 0;
  font-size: 0.85rem;
  font-weight: 600;
}

.required {
  color: var(--c-color-danger-text-normal);
}

.full-input {
  width: 100%;
  box-sizing: border-box;
}

.code-input {
  width: 100%;
  box-sizing: border-box;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 0.85rem;
  line-height: 1.5;
  resize: vertical;
}

.model-dropdown {
  position: relative;
  display: flex;
  flex-direction: column;
}

.combobox-wrap {
  position: relative;
  display: flex;
  align-items: center;
}

.combobox-wrap .agent-model-input {
  padding-inline-end: 2rem;
}

.combobox-toggle {
  position: absolute;
  inset-inline-end: 0.25rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 1.65rem;
  height: 1.65rem;
  color: var(--c-text-quiet);
  background: none;
  border: 0;
  border-radius: 4px;
  cursor: pointer;
}

.combobox-toggle:hover {
  color: var(--c-text-normal);
  background: var(--c-surface-sunken);
}

.dropdown-panel {
  margin-top: 0.25rem;
  padding: 0.35rem;
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: 6px;
  box-shadow: var(--c-shadow-md);
}

.dropdown-options {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  max-height: 10rem;
  overflow-y: auto;
}

.dropdown-option {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.4rem 0.55rem;
  font-size: 0.85rem;
  text-align: start;
  color: var(--c-text-normal);
  background: none;
  border: 0;
  border-radius: 4px;
  cursor: pointer;
}

.dropdown-option:hover,
.dropdown-option.selected {
  background: var(--c-surface-sunken);
}

.option-hint {
  font-size: 0.75rem;
  color: var(--c-text-quiet);
}

.dropdown-empty {
  padding: 0.35rem 0.55rem;
}

.warning-note {
  margin: 0;
  font-size: 0.8rem;
  color: var(--c-color-warning-text-normal, #9a6700);
}

.format-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
}

.mode-switch {
  display: inline-flex;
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

.schema-section {
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
}

.schema-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}

.schema-error {
  margin: 0;
  font-size: 0.8rem;
  color: var(--c-color-danger-text-normal);
}

.mapping-data {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  padding-top: 0.65rem;
  border-top: 1px solid var(--c-color-border-quiet);
}

.mapping-data-group {
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
}

.mapping-data-label {
  margin: 0;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--c-text-quiet);
}

.group {
  margin: 0;
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--c-text-quiet);
}

.tokens {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
}

.token {
  padding: 0.25rem 0.5rem;
  font-size: 0.8rem;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  color: var(--c-text-normal);
  background: var(--c-surface-sunken);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: 4px;
  cursor: pointer;
}

.hint {
  margin: 0;
  color: var(--c-text-quiet);
}

.small-hint {
  font-size: 0.8rem;
}

.native,
.native-input {
  padding: 0.45rem 0.6rem;
  font: inherit;
  font-size: 0.875rem;
  color: var(--c-text-normal);
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-border-quiet);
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
