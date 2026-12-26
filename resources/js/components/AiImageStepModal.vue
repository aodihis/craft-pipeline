<script setup lang="ts">
import { computed, ref, watch } from "vue";
import type { AiConfigOptions, AiModelOption, AiProviderOption } from "./AgentStepModal.vue";
import type { DataGroup, Option } from "./EntryStepModal.vue";

const props = defineProps<{
  open: boolean;
  handle: string;
  settings: Record<string, unknown>;
  ai: AiConfigOptions;
  volumes: Option[];
  dataGroups: DataGroup[];
}>();

const emit = defineEmits<{
  close: [];
  apply: [settings: Record<string, unknown>];
}>();

const tab = ref<"prompt" | "asset" | "model">("prompt");
const activeAssetField = ref<"folder" | "filename">("filename");
const modelOpen = ref(false);

const draftPrompt = ref("");
const draftSize = ref("");
const draftQuality = ref("");
const draftVolume = ref("");
const draftFolder = ref("");
const draftFilename = ref("");
const draftFilenameFormat = ref("");
const draftProvider = ref("");
const draftModel = ref("");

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
 * Resolves a saved volume ID or handle to the option value used in the select.
 */
function resolveVolumeValue(raw: unknown): string {
  if (typeof raw === "number") {
    const match = props.volumes.find((volume) => volume.id === raw);

    return match?.handle ?? String(raw);
  }

  if (typeof raw !== "string") {
    return "";
  }

  const trimmed = raw.trim();

  if (trimmed === "") {
    return "";
  }

  const match = props.volumes.find(
    (volume) => volume.handle === trimmed || String(volume.id) === trimmed,
  );

  return match?.handle ?? trimmed;
}

/**
 * Returns the select option value for a volume.
 */
function volumeValue(volume: Option): string {
  return volume.handle ?? (volume.id !== null ? String(volume.id) : "");
}

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) {
      return;
    }

    tab.value = "prompt";
    activeAssetField.value = "filename";
    modelOpen.value = false;
    draftPrompt.value = typeof props.settings.prompt === "string" ? props.settings.prompt : "";
    draftSize.value = typeof props.settings.size === "string" ? props.settings.size : "";
    draftQuality.value = typeof props.settings.quality === "string" ? props.settings.quality : "";
    draftVolume.value = resolveVolumeValue(props.settings.volume);
    draftFolder.value = typeof props.settings.folder === "string" ? props.settings.folder : "";
    draftFilename.value =
      typeof props.settings.filename === "string" ? props.settings.filename : "";
    draftFilenameFormat.value =
      typeof props.settings.filenameFormat === "string" ? props.settings.filenameFormat : "";
    draftProvider.value =
      typeof props.settings.provider === "string" ? props.settings.provider : "";
    draftModel.value = typeof props.settings.model === "string" ? props.settings.model : "";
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
 * Appends a Twig variable token into the prompt textarea.
 */
function insertPromptToken(path: string): void {
  draftPrompt.value = `${draftPrompt.value}{{ ${path} }}`;
}

/**
 * Appends a Twig variable token into the active folder or filename input.
 */
function insertAssetToken(path: string): void {
  const token = `{{ ${path} }}`;

  if (activeAssetField.value === "folder") {
    draftFolder.value = `${draftFolder.value}${token}`;
  } else {
    draftFilename.value = `${draftFilename.value}${token}`;
  }
}

/**
 * Commits the modal's draft AI image settings back to the step.
 */
function apply(): void {
  const next: Record<string, unknown> = {};

  if (draftPrompt.value.trim() !== "") {
    next.prompt = draftPrompt.value;
  }

  if (draftSize.value.trim() !== "") {
    next.size = draftSize.value.trim();
  }

  if (draftQuality.value.trim() !== "") {
    next.quality = draftQuality.value.trim();
  }

  if (draftVolume.value.trim() !== "") {
    next.volume = draftVolume.value.trim();
  }

  if (draftFolder.value.trim() !== "") {
    next.folder = draftFolder.value;
  }

  if (draftFilename.value.trim() !== "") {
    next.filename = draftFilename.value;
  }

  if (draftFilenameFormat.value.trim() !== "") {
    next.filenameFormat = draftFilenameFormat.value.trim();
  }

  if (draftProvider.value.trim() !== "") {
    next.provider = draftProvider.value.trim();
  }

  if (draftModel.value.trim() !== "") {
    next.model = draftModel.value.trim();
  }

  emit("apply", next);
}
</script>

<template>
  <craft-dialog
    class="ai-image-step-modal"
    :open.prop="open"
    label="Configure AI image"
    close-on-outside-click
    @craft-hide="emit('close')"
  >
    <div v-if="open" class="ai-image-modal-body">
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
          :class="{ active: tab === 'asset' }"
          :aria-selected="tab === 'asset'"
          @click="tab = 'asset'"
        >
          Asset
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
      </div>

      <div v-if="tab === 'prompt'" class="pane">
        <label class="field-label">
          <span>Prompt <span class="required">*</span></span>
          <textarea
            v-model="draftPrompt"
            class="native-input code-input ai-image-prompt-input"
            :class="{ 'is-missing': draftPrompt.trim() === '' }"
            rows="5"
            spellcheck="false"
            placeholder="An editorial illustration for {{ entry_saved.data.entry.title }}"
          />
        </label>

        <div class="field-row">
          <label class="field-label">
            <span>Size (optional)</span>
            <select v-model="draftSize" class="native full-input ai-image-size-select">
              <option value="">Provider default</option>
              <option value="1:1">Square (1:1)</option>
              <option value="3:2">Landscape (3:2)</option>
              <option value="2:3">Portrait (2:3)</option>
            </select>
          </label>

          <label class="field-label">
            <span>Quality (optional)</span>
            <select v-model="draftQuality" class="native full-input ai-image-quality-select">
              <option value="">Provider default</option>
              <option value="low">Low</option>
              <option value="medium">Medium</option>
              <option value="high">High</option>
            </select>
          </label>
        </div>

        <div class="mapping-data">
          <p class="group">Available data</p>
          <p class="hint small-hint">Click a variable to insert it into Prompt.</p>
          <div v-for="group in dataGroups" :key="group.label" class="mapping-data-group">
            <p class="mapping-data-label">{{ group.label }}</p>
            <div class="tokens">
              <button
                v-for="path in group.paths"
                :key="path"
                type="button"
                class="token ai-image-prompt-token"
                @click="insertPromptToken(path)"
              >
                {{ `\{\{ ${path} \}\}` }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <div v-else-if="tab === 'asset'" class="pane">
        <label class="field-label">
          <span>Asset volume <span class="required">*</span></span>
          <select
            v-model="draftVolume"
            class="native full-input ai-image-volume-select"
            :class="{ 'is-missing': draftVolume === '' }"
          >
            <option value="">Select a volume…</option>
            <option
              v-if="
                draftVolume !== '' && !volumes.some((volume) => volumeValue(volume) === draftVolume)
              "
              :value="draftVolume"
            >
              {{ draftVolume }}
            </option>
            <option
              v-for="volume in volumes"
              :key="volume.id ?? volume.handle ?? ''"
              :value="volumeValue(volume)"
            >
              {{ volume.name || volume.handle }}
            </option>
          </select>
        </label>

        <p v-if="volumes.length === 0" class="hint small-hint">
          No asset volumes found in Craft. Create one under Settings → Assets first.
        </p>

        <label class="field-label">
          <span>Folder (optional)</span>
          <input
            v-model="draftFolder"
            class="native-input full-input code-input ai-image-folder-input"
            type="text"
            spellcheck="false"
            placeholder="ai-images/{{ entry_saved.data.entry.slug }}"
            @focus="activeAssetField = 'folder'"
          />
          <span class="hint small-hint">
            Subfolder path inside the volume. Leave blank to save in the volume root.
          </span>
        </label>

        <div class="field-row">
          <label class="field-label">
            <span>Filename (optional)</span>
            <input
              v-model="draftFilename"
              class="native-input full-input code-input ai-image-filename-input"
              type="text"
              spellcheck="false"
              placeholder="{{ entry_saved.data.entry.slug }}-hero"
              @focus="activeAssetField = 'filename'"
            />
          </label>

          <label class="field-label">
            <span>Filename format</span>
            <select v-model="draftFilenameFormat" class="native full-input ai-image-format-select">
              <option value="">Auto (from provider)</option>
              <option value="png">PNG (.png)</option>
              <option value="jpg">JPG (.jpg)</option>
              <option value="webp">WebP (.webp)</option>
            </select>
          </label>
        </div>

        <p class="hint small-hint">
          Later steps read <code>{{ handle }}.data.assetId</code>,
          <code>{{ handle }}.data.filename</code>, or <code>{{ handle }}.data.url</code>.
        </p>

        <div class="mapping-data">
          <p class="group">Available data</p>
          <p class="hint small-hint">
            Click a variable to insert it into
            {{ activeAssetField === "folder" ? "Folder" : "Filename" }}.
          </p>
          <div v-for="group in dataGroups" :key="group.label" class="mapping-data-group">
            <p class="mapping-data-label">{{ group.label }}</p>
            <div class="tokens">
              <button
                v-for="path in group.paths"
                :key="path"
                type="button"
                class="token ai-image-asset-token"
                @click="insertAssetToken(path)"
              >
                {{ `\{\{ ${path} \}\}` }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <div v-else class="pane">
        <label class="field-label">
          <span>Provider</span>
          <select
            class="native full-input ai-image-provider-select"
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
          No image AI providers found in Craft's <code>config/ai.php</code>.
        </p>

        <div class="model-dropdown">
          <label class="field-label">
            <span>Model</span>
            <div class="combobox-wrap">
              <input
                v-model="draftModel"
                class="native-input full-input ai-image-model-input"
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
    </div>

    <div slot="footer" class="modal-footer">
      <craft-button type="button" class="ai-image-modal-cancel" @click="emit('close')">
        Cancel
      </craft-button>
      <craft-button type="button" variant="primary" class="ai-image-modal-apply" @click="apply">
        Done
      </craft-button>
    </div>
  </craft-dialog>
</template>

<style scoped>
.ai-image-step-modal {
  --c-dialog-inline-size: min(94vw, 54rem);
  --c-dialog-max-inline-size: min(94vw, 54rem);
}

.ai-image-modal-body {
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

.field-row {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.75rem;
}

.field-label {
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
  font-size: 0.85rem;
  font-weight: 500;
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

.combobox-wrap .ai-image-model-input {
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
