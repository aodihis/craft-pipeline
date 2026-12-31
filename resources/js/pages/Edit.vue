<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3";
import { computed, nextTick, reactive, ref, watch } from "vue";
import AgentStepModal from "../components/AgentStepModal.vue";
import AiImageStepModal from "../components/AiImageStepModal.vue";
import EntryStepModal from "../components/EntryStepModal.vue";
import FieldEditorModal from "../components/FieldEditorModal.vue";
import FindEntriesModal from "../components/FindEntriesModal.vue";
import FindUsersModal from "../components/FindUsersModal.vue";
import HttpRequestModal from "../components/HttpRequestModal.vue";
import RunPanel from "../components/RunPanel.vue";
import StepInspector from "../components/StepInspector.vue";
import TriggerInspector from "../components/TriggerInspector.vue";
import UpdateUserModal from "../components/UpdateUserModal.vue";
import { useCanvasPan } from "../composables/useCanvasPan";
import {
  describeTrigger,
  fieldsByType,
  groups,
  groupTone,
  isBuiltInTrigger,
  isEntryTrigger,
  isEntryWriteStep,
  isUserTrigger,
  outputsByType,
  stepTypes,
  triggers,
} from "../editor/catalog";
import {
  agentSchemaKeys,
  brokenRefs,
  cacheTagsText,
  canDropAt,
  canMoveStep,
  computeLoopSlotInside,
  createTrigger,
  defaultTriggerHandle,
  entryWriteSection,
  entryWriteType,
  findInvalidLoopIndices,
  handleError as validateHandle,
  hasSettingValue,
  isClearCacheMissing,
  isDelayMissing,
  isFieldMissing,
  isFindUsersLimitMissing,
  isLoopStep,
  isSelfPipelineRef,
  matchingLoopPartnerIndex,
  normalizeTriggerSettings,
  parsePositiveInt,
  runPipelineInputText,
  schemaPropertyPaths,
  serializeTriggerSettings,
  stringSetting,
  triggerEntryTypes,
  triggerStatus,
  triggerStatusLabel,
  triggerSummary,
  uniqueNodeHandle,
} from "../editor/graph";
import { csrfHeaders } from "../editor/utils";
import type {
  AiConfigOptions,
  CustomStepDefinition,
  CustomTriggerDefinition,
  DataGroup,
  EditorTarget,
  EntryFieldOption,
  EntryTypeOption,
  EnvVarOption,
  Field,
  Option,
  PipelineOption,
  SavedPipeline,
  SectionOption,
  Step,
  StepType,
  Trigger,
} from "../editor/types";

const props = withDefaults(
  defineProps<{
    title?: string | null;
    id: number | null;
    indexUrl: string;
    saveUrl?: string;
    deleteUrl?: string | null;
    duplicateUrl?: string | null;
    exportUrl?: string | null;
    pauseUrl?: string | null;
    resumeUrl?: string | null;
    runUrl?: string | null;
    dryRunUrl?: string | null;
    testHttpUrl?: string;
    pipeline?: SavedPipeline | null;
    errors?: Record<string, string>;
    sections?: SectionOption[];
    entryTypes?: EntryTypeOption[];
    sites?: Option[];
    volumes?: Option[];
    authors?: Option[];
    userGroups?: Option[];
    userFields?: EntryFieldOption[];
    pipelines?: PipelineOption[];
    envVars?: EnvVarOption[];
    ai?: AiConfigOptions;
    aiImage?: AiConfigOptions;
    customSteps?: CustomStepDefinition[];
    customTriggers?: CustomTriggerDefinition[];
  }>(),
  {
    saveUrl: "",
    deleteUrl: null,
    duplicateUrl: null,
    exportUrl: null,
    pauseUrl: null,
    resumeUrl: null,
    runUrl: null,
    dryRunUrl: null,
    testHttpUrl: "",
    pipeline: null,
    errors: () => ({}),
    sections: () => [],
    entryTypes: () => [],
    sites: () => [],
    volumes: () => [],
    authors: () => [],
    userGroups: () => [],
    userFields: () => [],
    pipelines: () => [],
    envVars: () => [],
    ai: () => ({ defaultProvider: null, defaultModel: null, providers: [] }),
    aiImage: () => ({ defaultProvider: null, defaultModel: null, providers: [] }),
    customSteps: () => [],
    customTriggers: () => [],
  },
);

const allStepTypes = computed<StepType[]>(() => [
  ...stepTypes,
  ...props.customSteps.map((step) => ({
    type: step.type,
    label: step.label,
    icon: step.icon || "puzzle-piece",
    group: step.group || "Custom",
    about: step.about ?? "",
  })),
]);

const allGroups = computed<string[]>(() => [
  ...new Set([...groups, ...props.customSteps.map((step) => step.group || "Custom")]),
]);

const allOutputsByType = computed<Record<string, string[]>>(() => ({
  ...outputsByType,
  ...Object.fromEntries(props.customSteps.map((step) => [step.type, step.outputs ?? []])),
}));

const allFieldsByType = computed<Record<string, Field[]>>(() => ({
  ...fieldsByType,
  ...Object.fromEntries(props.customSteps.map((step) => [step.type, step.fields ?? []])),
}));

const initialUsedHandles = new Set<string>(
  (props.pipeline?.steps ?? []).map((step) => step.handle),
);

const initialTriggers: Trigger[] =
  props.pipeline && props.pipeline.triggers.length > 0
    ? props.pipeline.triggers.map((trigger) => {
        const handle =
          trigger.handle && trigger.handle.trim() !== ""
            ? trigger.handle
            : uniqueNodeHandle(
                defaultTriggerHandle(trigger.type, props.customTriggers),
                initialUsedHandles,
              );

        initialUsedHandles.add(handle);

        return createTrigger(
          trigger.type,
          trigger.id ?? null,
          trigger.settings,
          handle,
          props.customTriggers,
        );
      })
    : [createTrigger("manual", null, undefined, "manual")];

const initialSteps: Step[] = (props.pipeline?.steps ?? []).map((step) => ({
  id: crypto.randomUUID(),
  type: step.type,
  handle: step.handle,
  settings: { ...step.settings },
}));

const pipeline = reactive({
  name: props.pipeline?.name ?? "",
  enabled: props.pipeline?.enabled ?? true,
  triggers: initialTriggers as Trigger[],
  steps: initialSteps,
});

const saving = ref(false);
const pausedAt = ref<string | null>(props.pipeline?.pausedAt ?? null);
const pausedReason = ref<string | null>(props.pipeline?.pausedReason ?? null);
const togglingPause = ref(false);
const pauseError = ref<string | null>(null);
const isPaused = computed(() => pausedAt.value !== null);
const serverErrors = ref<Record<string, string>>({});
const openRunPanel = ref<"dry" | "live" | null>(null);

const hasManualTrigger = computed(() =>
  pipeline.triggers.some((trigger) => trigger.type === "manual"),
);

const hasUserTrigger = computed(() =>
  pipeline.triggers.some((trigger) => isUserTrigger(trigger.type)),
);

const hasAgentStep = computed(() => pipeline.steps.some((step) => step.type === "agent"));

const selected = ref<string | null>(null);
const adding = ref<number | null>(null);
const dragging = ref<number | null>(null);
const dropSlot = ref<number | null>(null);
const announcement = ref("");
const page = ref<HTMLElement | null>(null);
const canvas = ref<HTMLElement | null>(null);
const search = ref("");
const searchInput = ref<HTMLInputElement[]>([]);

const activeModal = ref<
  "find" | "findUsers" | "entry" | "updateUser" | "agent" | "aiImage" | "http" | null
>(null);

const editorField = ref<EditorTarget | null>(null);

const { startPan, onCanvasClick } = useCanvasPan(
  canvas,
  () => {
    selected.value = null;
  },
  (event) => {
    if (
      adding.value !== null &&
      (!(event.target instanceof Element) || !event.target.closest(".menu, .add"))
    ) {
      adding.value = null;
    }
  },
);

const selectedTriggerIndex = computed(() =>
  pipeline.triggers.findIndex((trigger) => trigger.id === selected.value),
);

const selectedTrigger = computed(() =>
  selectedTriggerIndex.value >= 0 ? pipeline.triggers[selectedTriggerIndex.value] : undefined,
);

const selectedStep = computed(() => pipeline.steps.find((step) => step.id === selected.value));

const selectedIndex = computed(() =>
  pipeline.steps.findIndex((step) => step.id === selected.value),
);

const panel = computed(() => {
  if (selectedTrigger.value) {
    const info = describeTrigger(selectedTrigger.value.type, props.customTriggers);

    return {
      title: info.label,
      about: info.about || "Starts the pipeline",
      icon: info.icon,
      tone: "trigger",
    };
  }

  if (selectedStep.value) {
    const step = describe(selectedStep.value.type);

    return {
      title: step.label,
      about: step.about,
      icon: step.icon,
      tone: groupTone(step.group),
    };
  }

  return null;
});

const invalidLoopIndices = computed<Set<number>>(() => findInvalidLoopIndices(pipeline.steps));
const loopSlotInside = computed<boolean[]>(() => computeLoopSlotInside(pipeline.steps));

const handleCounts = computed<Map<string, number>>(() => {
  const counts = new Map<string, number>();

  for (const trigger of pipeline.triggers) {
    counts.set(trigger.handle, (counts.get(trigger.handle) ?? 0) + 1);
  }

  for (const step of pipeline.steps) {
    counts.set(step.handle, (counts.get(step.handle) ?? 0) + 1);
  }

  return counts;
});

const statuses = computed(() =>
  pipeline.steps.map((step, index) => {
    if (
      handleError(step) ||
      invalidLoopIndices.value.has(index) ||
      isSelfPipelineRef(step, props.id, props.pipelines) ||
      stepBrokenRefs(step, index).length > 0
    ) {
      return "error";
    }

    if (step.type === "clearCache") {
      return isClearCacheMissing(step) ? "setup" : "ok";
    }

    if (step.type === "runPipeline") {
      return hasSettingValue(step, "pipeline") ? "ok" : "setup";
    }

    if (step.type === "delay") {
      return isDelayMissing(step) ? "setup" : "ok";
    }

    if (step.type === "loopStart") {
      if (!hasSettingValue(step, "items")) {
        return "setup";
      }

      if (hasSettingValue(step, "maxIterations")) {
        const raw = String(step.settings.maxIterations).trim();

        return /^\d+$/.test(raw) && Number(raw) > 0 ? "ok" : "setup";
      }

      return "ok";
    }

    if (step.type === "findEntries") {
      const limit = Number(step.settings.limit);

      return Number.isInteger(limit) && limit > 0 ? "ok" : "setup";
    }

    if (step.type === "findUsers") {
      return isFindUsersLimitMissing(step) ? "setup" : "ok";
    }

    if (step.type === "updateUser") {
      return hasUserTrigger.value || hasSettingValue(step, "user") ? "ok" : "setup";
    }

    if (step.type === "updateEntry") {
      return hasSettingValue(step, "entry") ? "ok" : "setup";
    }

    if (step.type === "agent") {
      return hasSettingValue(step, "prompt") ? "ok" : "setup";
    }

    if (step.type === "aiImage") {
      return hasSettingValue(step, "prompt") && hasSettingValue(step, "volume") ? "ok" : "setup";
    }

    if (step.type === "httpRequest") {
      return hasSettingValue(step, "url") ? "ok" : "setup";
    }

    if (step.type === "createEntry") {
      const section = entryWriteSection(step, props.sections);
      const entryType = entryWriteType(step, props.sections, props.entryTypes);

      if (!section || !entryType) {
        return "setup";
      }

      return entryType.hasTitleField !== false && !hasSettingValue(step, "title") ? "setup" : "ok";
    }

    return fieldsFor(step).some((field) => isFieldMissing(step, field)) ? "setup" : "ok";
  }),
);

const attention = computed(() => statuses.value.filter((status) => status !== "ok").length);

const allErrors = computed<Record<string, string>>(() => ({
  ...props.errors,
  ...serverErrors.value,
}));

const validationErrors = computed(() => Object.values(allErrors.value));

const selectedStepServerError = computed(() =>
  selectedIndex.value >= 0 ? nodeServerError("steps", selectedIndex.value) : null,
);

const selectedTriggerServerError = computed(() =>
  selectedTriggerIndex.value >= 0 ? nodeServerError("triggers", selectedTriggerIndex.value) : null,
);

const isNameMissing = computed(() => pipeline.name.trim() === "");

const saveDisabledReason = computed(() => {
  if (saving.value) {
    return null;
  }

  if (isNameMissing.value) {
    return "Enter a pipeline name";
  }

  if (
    !pipeline.triggers.every(
      (trigger) => triggerStatus(trigger, handleCounts.value, props.customTriggers) === "ok",
    )
  ) {
    return "Finish configuring all triggers";
  }

  if (attention.value > 0) {
    return "Finish setting up all steps";
  }

  return null;
});

const canSave = computed(
  () =>
    !saving.value &&
    !isNameMissing.value &&
    attention.value === 0 &&
    invalidLoopIndices.value.size === 0 &&
    pipeline.triggers.every(
      (trigger) => triggerStatus(trigger, handleCounts.value, props.customTriggers) === "ok",
    ),
);

const selectedTriggerHandleError = computed(() =>
  selectedTrigger.value ? handleError(selectedTrigger.value) : null,
);

const selectedHandleError = computed(() =>
  selectedStep.value ? handleError(selectedStep.value) : null,
);

const selectedLoopError = computed(() =>
  selectedIndex.value >= 0 &&
  selectedStep.value?.type === "delay" &&
  invalidLoopIndices.value.has(selectedIndex.value)
    ? "Delay steps are not supported inside loops."
    : null,
);

const selectedSelfPipelineError = computed(() =>
  selectedStep.value && isSelfPipelineRef(selectedStep.value, props.id, props.pipelines)
    ? "A pipeline cannot run itself."
    : null,
);

const selectedBroken = computed(() =>
  selectedStep.value ? stepBrokenRefs(selectedStep.value, selectedIndex.value) : [],
);

const selectedLoopPartnerHandle = computed(() => {
  if (selectedIndex.value < 0) {
    return null;
  }

  const partner = matchingLoopPartnerIndex(pipeline.steps, selectedIndex.value);

  return partner >= 0 ? (pipeline.steps[partner]?.handle ?? null) : null;
});

const dataGroups = computed<DataGroup[]>(() => {
  const triggerGroups: DataGroup[] = pipeline.triggers.map((trigger) => {
    const basePaths = [`${trigger.handle}.type`, `${trigger.handle}.time`];

    if (trigger.type === "assetSaved") {
      return {
        label: `Trigger (${trigger.handle})`,
        paths: [
          ...basePaths,
          `${trigger.handle}.data.asset.id`,
          `${trigger.handle}.data.asset.filename`,
          `${trigger.handle}.data.asset.title`,
          `${trigger.handle}.data.asset.alt`,
          `${trigger.handle}.data.asset.url`,
          `${trigger.handle}.data.asset.mimeType`,
        ],
      };
    }

    if (isUserTrigger(trigger.type)) {
      const userFieldHandles = props.userFields.map((field) => field.handle);

      return {
        label: `Trigger (${trigger.handle})`,
        hint:
          userFieldHandles.length > 0
            ? undefined
            : `Custom fields on the user are also available as ${trigger.handle}.data.user.<fieldHandle>.`,
        paths: [
          ...basePaths,
          `${trigger.handle}.data.user.id`,
          `${trigger.handle}.data.user.username`,
          `${trigger.handle}.data.user.email`,
          `${trigger.handle}.data.user.fullName`,
          `${trigger.handle}.data.user.firstName`,
          `${trigger.handle}.data.user.lastName`,
          `${trigger.handle}.data.user.status`,
          `${trigger.handle}.data.user.admin`,
          `${trigger.handle}.data.user.groups`,
          ...(trigger.type === "userSaved" ? [`${trigger.handle}.data.changedFields`] : []),
          ...userFieldHandles.map((fieldHandle) => `${trigger.handle}.data.user.${fieldHandle}`),
        ],
      };
    }

    if (!isEntryTrigger(trigger.type)) {
      const custom = props.customTriggers.find((item) => item.type === trigger.type);
      const customOutputs = (custom?.outputs ?? []).map((key) => `${trigger.handle}.data.${key}`);

      return {
        label: `Trigger (${trigger.handle})`,
        paths: [...basePaths, ...customOutputs],
      };
    }

    const customFieldHandles = [
      ...new Set(
        availableEntryTypes(trigger)
          .filter(
            (type) =>
              trigger.settings.entryTypes.length === 0 ||
              trigger.settings.entryTypes.includes(type.id),
          )
          .flatMap((type) => (type.fields ?? []).map((field) => field.handle)),
      ),
    ];

    return {
      label: `Trigger (${trigger.handle})`,
      hint:
        customFieldHandles.length > 0
          ? undefined
          : `Custom fields on the entry are also available as ${trigger.handle}.data.entry.<fieldHandle>.`,
      paths: [
        ...basePaths,
        `${trigger.handle}.data.entry.id`,
        `${trigger.handle}.data.entry.title`,
        `${trigger.handle}.data.entry.slug`,
        `${trigger.handle}.data.entry.url`,
        `${trigger.handle}.data.entry.status`,
        ...(trigger.type === "entrySaved" ? [`${trigger.handle}.data.changedFields`] : []),
        ...customFieldHandles.map((fieldHandle) => `${trigger.handle}.data.entry.${fieldHandle}`),
      ],
    };
  });

  const stepPaths = pipeline.steps
    .slice(0, Math.max(selectedIndex.value, 0))
    .flatMap(stepDataPaths);

  return [
    ...triggerGroups,
    ...(selectedIndex.value >= 0 && isStepInLoop(selectedIndex.value)
      ? [
          {
            label: "Loop",
            hint: "Available inside this loop. For object items, read properties like loop.item.title.",
            paths: ["loop.item", "loop.index", "loop.count", "loop.first", "loop.last"],
          },
        ]
      : []),
    ...(stepPaths.length > 0
      ? [
          {
            label: "Earlier steps",
            paths: stepPaths,
          },
        ]
      : []),
  ];
});

const hasEarlierStepOutputs = computed(() =>
  dataGroups.value.some((group) => group.label === "Earlier steps"),
);

watch(selected, () => {
  activeModal.value = null;
  editorField.value = null;
});

const matches = computed(() => {
  const query = search.value.trim().toLowerCase();
  const insideLoop = adding.value !== null && isInsideLoopSlot(adding.value);

  return allStepTypes.value.filter((step) => {
    if (step.type === "loopEnd") {
      return false;
    }

    if (insideLoop && (step.type === "loopStart" || step.type === "delay")) {
      return false;
    }

    return step.label.toLowerCase().includes(query);
  });
});

const slots = computed(() =>
  Array.from({ length: pipeline.steps.length + 1 }, (_, index) => index),
);

/**
 * Returns the first server validation message targeting a trigger or step index.
 */
function nodeServerError(kind: "steps" | "triggers", index: number): string | null {
  const exact = `${kind}.${index}`;
  const prefix = `${exact}.`;

  for (const [key, message] of Object.entries(allErrors.value)) {
    if (key === exact || key.startsWith(prefix)) {
      return message;
    }
  }

  return null;
}

/**
 * Returns why a node's handle cannot be used, or null when it can.
 */
function handleError(node: { id: string; handle: string }): string | null {
  return validateHandle(node, handleCounts.value);
}

/**
 * Returns the display details of a step type.
 */
function describe(type: string): StepType {
  return (
    allStepTypes.value.find((step) => step.type === type) ?? {
      type,
      label: type,
      icon: "puzzle-piece",
      group: "Custom",
      about: "",
    }
  );
}

/**
 * Returns the settings fields of a step.
 */
function fieldsFor(step: Step): Field[] {
  return allFieldsByType.value[step.type] ?? [];
}

/**
 * Returns the output keys a step exposes to later steps.
 */
function stepOutputs(step: Step): string[] {
  if (step.type === "agent") {
    const keys = agentSchemaKeys(step.settings.schema);

    if (keys.length > 0) {
      return ["text", ...keys];
    }

    return step.settings.outputFormat === "json" ? ["text", "json"] : ["text"];
  }

  if (step.type === "httpRequest") {
    return [
      "status",
      "headers",
      "body",
      ...schemaPropertyPaths(step.settings.responseSchema, "body"),
    ];
  }

  return allOutputsByType.value[step.type] ?? [];
}

/**
 * Returns the Twig data paths a step exposes to later steps.
 */
function stepDataPaths(step: Step): string[] {
  if (step.type === "transform") {
    return [`${step.handle}.data`];
  }

  return stepOutputs(step).map((key) => `${step.handle}.data.${key}`);
}

/**
 * Returns entry types belonging to a trigger's selected sections.
 */
function availableEntryTypes(trigger: Trigger): EntryTypeOption[] {
  return triggerEntryTypes(trigger, props.sections, props.entryTypes);
}

/**
 * Returns whether a handle matches a built-in or custom trigger's default handle.
 */
function isDefaultTriggerHandle(handle: string): boolean {
  const bases = [
    ...triggers.map((item) => defaultTriggerHandle(item.value)),
    ...props.customTriggers.map((custom) =>
      defaultTriggerHandle(custom.type, props.customTriggers),
    ),
  ];

  return bases.some((base) => {
    if (handle === base) {
      return true;
    }

    if (!handle.startsWith(`${base}_`)) {
      return false;
    }

    return /^\d+$/.test(handle.slice(base.length + 1));
  });
}

/**
 * Updates default handles, normalizes settings and removes Single sections when a trigger changes type.
 */
function onTriggerTypeChange(trigger: Trigger): void {
  if (isDefaultTriggerHandle(trigger.handle)) {
    trigger.handle = uniqueNodeHandle(
      defaultTriggerHandle(trigger.type, props.customTriggers),
      usedNodeHandles(trigger.id),
    );
  }

  trigger.settings = isBuiltInTrigger(trigger.type)
    ? normalizeTriggerSettings(trigger.type, trigger.settings)
    : ({} as Trigger["settings"]);

  if (trigger.type !== "entryCreated") {
    return;
  }

  const allowed = new Set(
    props.sections.filter((section) => section.type !== "single").map((section) => section.id),
  );

  const filtered = trigger.settings.sections.filter((id) => allowed.has(id));

  if (filtered.length !== trigger.settings.sections.length) {
    trigger.settings.sections = filtered;

    const validTypes = new Set(availableEntryTypes(trigger).map((type) => type.id));

    trigger.settings.entryTypes = trigger.settings.entryTypes.filter((id) => validTypes.has(id));
  }
}

/**
 * Returns the set of handles currently used by all triggers and steps.
 */
function usedNodeHandles(excludeId?: string): Set<string> {
  const used = new Set<string>();

  for (const trigger of pipeline.triggers) {
    if (trigger.id !== excludeId) {
      used.add(trigger.handle);
    }
  }

  for (const step of pipeline.steps) {
    if (step.id !== excludeId) {
      used.add(step.handle);
    }
  }

  return used;
}

/**
 * Returns the status text of a step node.
 */
function statusLabel(index: number): string {
  const status = statuses.value[index];

  if (status === "error") {
    const step = pipeline.steps[index];

    if (handleError(step)) {
      return "Invalid handle";
    }

    if (isSelfPipelineRef(step, props.id, props.pipelines)) {
      return "Self-call not allowed";
    }

    if (invalidLoopIndices.value.has(index)) {
      return step.type === "delay" ? "Delay not allowed in loop" : "Unpaired loop";
    }

    return "Broken reference";
  }

  return status === "ok" ? "Ready" : "Needs setup";
}

/**
 * Moves focus to the element matching a selector once the page has re-rendered.
 */
async function focusAfterRender(selector: string): Promise<void> {
  await nextTick();
  page.value?.querySelector<HTMLElement>(selector)?.focus();
}

/**
 * Closes the step picker and returns focus to the "+" that opened it.
 */
function closePicker(slot: number): void {
  adding.value = null;
  void focusAfterRender(`[data-add="${slot}"]`);
}

/**
 * Closes the drawer and returns focus to the node that was open.
 */
function closeDrawer(): void {
  const id = selected.value;

  selected.value = null;
  void focusAfterRender(`[data-step="${id}"]`);
}

/**
 * Opens or closes the step picker at a connector slot and focuses its search.
 */
async function togglePicker(slot: number): Promise<void> {
  adding.value = adding.value === slot ? null : slot;
  search.value = "";

  if (adding.value !== null) {
    await nextTick();
    searchInput.value[0]?.focus();
  }
}

/**
 * Adds a new manual trigger to the pipeline and selects it.
 */
function addTrigger(): void {
  const trigger = createTrigger(
    "manual",
    null,
    undefined,
    uniqueNodeHandle("manual", usedNodeHandles()),
  );

  pipeline.triggers.push(trigger);
  selected.value = trigger.id;
  void focusAfterRender(`[data-step="${trigger.id}"]`);
}

/**
 * Removes a trigger when at least one other trigger remains.
 */
function removeTrigger(id: string): void {
  if (pipeline.triggers.length <= 1) {
    return;
  }

  const index = pipeline.triggers.findIndex((trigger) => trigger.id === id);

  if (index === -1) {
    return;
  }

  pipeline.triggers.splice(index, 1);
  selected.value = null;
}

/**
 * Returns whether a connector slot falls inside an open loop block.
 */
function isInsideLoopSlot(slot: number): boolean {
  return loopSlotInside.value[slot] ?? false;
}

/**
 * Returns whether a step sits inside a loop block (between loopStart and loopEnd).
 */
function isStepInLoop(index: number): boolean {
  const step = pipeline.steps[index];

  return step !== undefined && !isLoopStep(step.type) && isInsideLoopSlot(index);
}

/**
 * Returns the handles a step reads from that are not an active trigger or earlier step.
 */
function stepBrokenRefs(step: Step, index: number): string[] {
  return brokenRefs(
    step,
    index,
    pipeline.triggers,
    pipeline.steps,
    isStepInLoop(index),
    fieldsFor(step),
  );
}

/**
 * Builds a handle from the step type, numbered from 2 only when another step already uses it.
 */
function newHandle(type: string): string {
  const raw = describe(type)
    .label.toLowerCase()
    .replace(/[^a-z0-9]+/g, "_")
    .replace(/^_+|_+$/g, "");

  const base = raw === "" || /^\d/.test(raw) ? `step_${raw}` : raw;

  return uniqueNodeHandle(base, usedNodeHandles());
}

/**
 * Copies a step to just after itself and selects the copy.
 */
function duplicateStep(index: number): void {
  const original = pipeline.steps[index];

  const copy = {
    id: crypto.randomUUID(),
    type: original.type,
    handle: newHandle(original.type),
    settings: JSON.parse(JSON.stringify(original.settings)) as Record<string, unknown>,
  };

  pipeline.steps.splice(index + 1, 0, copy);
  selected.value = copy.id;
}

/**
 * Inserts a new step of the given type at a position and selects it.
 */
function addStep(type: string, position: number): void {
  if (type === "loopStart") {
    const startStep: Step = {
      id: crypto.randomUUID(),
      type: "loopStart",
      handle: newHandle("loopStart"),
      settings: {},
    };

    const endStep: Step = {
      id: crypto.randomUUID(),
      type: "loopEnd",
      handle: newHandle("loopEnd"),
      settings: {},
    };

    pipeline.steps.splice(position, 0, startStep, endStep);
    selected.value = startStep.id;
    adding.value = null;
    void focusAfterRender(`[data-step="${startStep.id}"]`);

    return;
  }

  const step = { id: crypto.randomUUID(), type, handle: newHandle(type), settings: {} };

  pipeline.steps.splice(position, 0, step);
  selected.value = step.id;
  adding.value = null;
  void focusAfterRender(`[data-step="${step.id}"]`);
}

/**
 * Removes a step (and its matching loop partner when removing a loop boundary) and clears the selection.
 */
function removeStep(id: string): void {
  const index = pipeline.steps.findIndex((step) => step.id === id);

  if (index === -1) {
    return;
  }

  if (isLoopStep(pipeline.steps[index].type)) {
    const partner = matchingLoopPartnerIndex(pipeline.steps, index);
    const toRemove = partner === -1 ? [index] : [index, partner].toSorted((a, b) => b - a);

    for (const target of toRemove) {
      pipeline.steps.splice(target, 1);
    }
  } else {
    pipeline.steps.splice(index, 1);
  }

  selected.value = null;
}

/**
 * Moves a step one place up or down and announces its new position.
 */
function moveStep(index: number, direction: -1 | 1): void {
  if (!canMoveStep(pipeline.steps, index, direction)) {
    return;
  }

  const target = index + direction;
  const [step] = pipeline.steps.splice(index, 1);

  pipeline.steps.splice(target, 0, step);
  announcement.value = `${describe(step.type).label} moved to position ${target + 1} of ${pipeline.steps.length}`;
}

/**
 * Moves the focused step with Alt and an arrow key.
 */
async function onNodeKey(event: KeyboardEvent, index: number): Promise<void> {
  if (event.altKey && (event.key === "ArrowUp" || event.key === "ArrowDown")) {
    event.preventDefault();

    const id = pipeline.steps[index].id;

    moveStep(index, event.key === "ArrowUp" ? -1 : 1);
    await focusAfterRender(`[data-step="${id}"]`);
  }
}

/**
 * Clears the drop highlight when the drag leaves a connector, not when it enters a child.
 */
function leaveSlot(event: DragEvent): void {
  const connector = event.currentTarget as Element;

  if (!connector.contains(event.relatedTarget as Node | null)) {
    dropSlot.value = null;
  }
}

/**
 * Highlights a connector slot as a drop target unless dropping there would not move the step or would break loops.
 */
function overSlot(slot: number): void {
  const from = dragging.value;

  if (from === null) {
    dropSlot.value = null;

    return;
  }

  if (dropSlot.value === slot) {
    return;
  }

  dropSlot.value = canDropAt(pipeline.steps, from, slot) ? slot : null;
}

/**
 * Moves the dragged step to a connector slot.
 */
function dropAt(slot: number): void {
  if (dragging.value !== null && canDropAt(pipeline.steps, dragging.value, slot)) {
    const from = dragging.value;
    const [step] = pipeline.steps.splice(from, 1);

    pipeline.steps.splice(from < slot ? slot - 1 : slot, 0, step);
  }

  endDrag();
}

/**
 * Clears the drag state.
 */
function endDrag(): void {
  dragging.value = null;
  dropSlot.value = null;
}

/**
 * Replaces the selected step's settings while preserving any step-level runIf condition.
 */
function assignStepSettings(settings: Record<string, unknown>): void {
  if (!selectedStep.value) {
    return;
  }

  const runIf = selectedStep.value.settings.runIf;

  selectedStep.value.settings =
    typeof runIf === "string" && runIf.trim() !== "" ? { ...settings, runIf } : settings;
}

/**
 * Updates or clears the optional step-level runIf Twig condition.
 */
function setRunIf(value: string): void {
  if (!selectedStep.value) {
    return;
  }

  if (value.trim() === "") {
    delete selectedStep.value.settings.runIf;

    return;
  }

  selectedStep.value.settings.runIf = value;
}

/**
 * Applies settings from a step configuration modal and closes it.
 */
function applyStepModal(settings: Record<string, unknown>): void {
  assignStepSettings(settings);
  activeModal.value = null;
}

/**
 * Reads the initial text value shown when opening the field editor modal for a step setting.
 */
function editorFieldValue(step: Step, key: string): string {
  if (step.type === "clearCache" && key === "tags") {
    return cacheTagsText(step);
  }

  if (step.type === "runPipeline" && key === "input") {
    return runPipelineInputText(step);
  }

  return stringSetting(step, key);
}

/**
 * Saves the field editor modal's updated value back to the selected step.
 */
function applyFieldEditor(value: string): void {
  if (!selectedStep.value || !editorField.value) {
    return;
  }

  const key = editorField.value.key;

  if (key === "runIf") {
    setRunIf(value);
  } else if (
    (selectedStep.value.type === "clearCache" ||
      selectedStep.value.type === "runPipeline" ||
      selectedStep.value.type === "delay") &&
    value.trim() === ""
  ) {
    delete selectedStep.value.settings[key];
  } else if (selectedStep.value.type === "delay" && key === "amount") {
    selectedStep.value.settings.amount = parsePositiveInt(value) ?? value;
  } else {
    selectedStep.value.settings[key] = value;
  }

  editorField.value = null;
}

/**
 * Saves the pipeline to the control panel backend.
 */
function savePipeline(): void {
  if (!canSave.value || !props.saveUrl) {
    return;
  }

  const payload = {
    name: pipeline.name.trim(),
    enabled: pipeline.enabled,
    triggers: pipeline.triggers.map((trigger) => ({
      id: trigger.savedId,
      handle: trigger.handle,
      type: trigger.type,
      settings: serializeTriggerSettings(trigger, props.customTriggers),
    })),
    steps: pipeline.steps.map((step) => ({
      handle: step.handle,
      type: step.type,
      settings: { ...step.settings },
    })),
  };

  const options = {
    onStart: () => {
      saving.value = true;
      serverErrors.value = {};
    },
    onError: (errors: Record<string, string>) => {
      serverErrors.value = errors;
    },
    onFinish: () => {
      saving.value = false;
    },
  };

  if (props.id === null) {
    router.post(props.saveUrl, payload, options);
  } else {
    router.put(props.saveUrl, payload, options);
  }
}

/**
 * Duplicates the current pipeline as a disabled copy.
 */
function duplicatePipeline(): void {
  if (!props.duplicateUrl) {
    return;
  }

  router.post(props.duplicateUrl);
}

/**
 * Deletes the current pipeline.
 */
function deletePipeline(): void {
  if (!props.deleteUrl) {
    return;
  }

  const label = pipeline.name.trim() || "this pipeline";

  if (!window.confirm(`Are you sure you want to delete “${label}”?`)) {
    return;
  }

  router.delete(props.deleteUrl);
}

/**
 * Toggles the dry-run or live manual run bar so only one is open at a time.
 */
function toggleRunPanel(mode: "dry" | "live"): void {
  openRunPanel.value = openRunPanel.value === mode ? null : mode;
}

/**
 * Pauses or resumes the saved pipeline.
 */
async function togglePause(action: "pause" | "resume"): Promise<void> {
  const url = action === "pause" ? props.pauseUrl : props.resumeUrl;

  if (!url || togglingPause.value) {
    return;
  }

  togglingPause.value = true;
  pauseError.value = null;

  try {
    const response = await fetch(url, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        Accept: "application/json",
        ...csrfHeaders(),
      },
    });

    if (!response.ok) {
      pauseError.value = `Could not ${action} pipeline (${response.status}).`;

      return;
    }

    const payload = (await response.json().catch(() => null)) as {
      pausedAt?: string | null;
      pausedReason?: string | null;
    } | null;

    if (payload === null) {
      pauseError.value = `Could not ${action} pipeline.`;

      return;
    }

    pausedAt.value = payload.pausedAt ?? null;
    pausedReason.value = payload.pausedReason ?? null;
  } catch {
    pauseError.value = `Could not reach the server to ${action} the pipeline.`;
  } finally {
    togglingPause.value = false;
  }
}
</script>

<template>
  <div ref="page" class="page">
    <Head :title="pipeline.name.trim() || 'New pipeline'" />
    <div class="bar">
      <div class="bar-main">
        <craft-input
          v-model="pipeline.name"
          class="name"
          :class="{ 'is-missing': isNameMissing }"
          placeholder="Pipeline name"
        />
        <div class="controls">
          <label class="enabled">
            <craft-switch
              :checked="pipeline.enabled"
              @change="pipeline.enabled = $event.target.checked"
            />
            Enabled
          </label>
          <craft-button-group>
            <craft-button
              type="button"
              variant="primary"
              class="save-pipeline"
              :disabled="!canSave"
              :title="saveDisabledReason ?? undefined"
              @click="savePipeline"
            >
              {{ saving ? "Saving..." : "Save" }}
            </craft-button>
            <craft-action-menu label="More actions">
              <craft-button
                slot="invoker"
                type="button"
                variant="primary"
                icon=""
                class="pipeline-actions-toggle"
              >
                <craft-icon name="chevron-down" label="More actions" />
              </craft-button>
              <div slot="content">
                <craft-action-item
                  v-if="runUrl && hasManualTrigger"
                  icon="play"
                  class="run-now-toggle"
                  @click="toggleRunPanel('live')"
                >
                  Run now
                </craft-action-item>
                <craft-action-item
                  v-if="dryRunUrl"
                  icon="play"
                  class="dry-run-toggle"
                  @click="toggleRunPanel('dry')"
                >
                  Dry run
                </craft-action-item>
                <craft-action-item
                  v-if="isPaused && resumeUrl"
                  icon="play"
                  class="resume-pipeline"
                  :disabled="togglingPause"
                  @click="togglePause('resume')"
                >
                  Resume
                </craft-action-item>
                <craft-action-item
                  v-else-if="!isPaused && pauseUrl"
                  icon="pause"
                  class="pause-pipeline"
                  :disabled="togglingPause"
                  @click="togglePause('pause')"
                >
                  Pause
                </craft-action-item>
                <craft-action-item
                  v-if="duplicateUrl"
                  icon="copy"
                  class="duplicate-pipeline"
                  @click="duplicatePipeline"
                >
                  Duplicate
                </craft-action-item>
                <craft-action-item
                  v-if="exportUrl"
                  :href="exportUrl"
                  icon="download"
                  class="export-pipeline"
                >
                  Export JSON
                </craft-action-item>
                <craft-action-item :href="indexUrl" icon="xmark" class="cancel-pipeline">
                  Cancel
                </craft-action-item>
                <template v-if="deleteUrl">
                  <hr />
                  <craft-action-item
                    icon="trash"
                    variant="danger"
                    class="delete-pipeline"
                    @click="deletePipeline"
                  >
                    Delete
                  </craft-action-item>
                </template>
              </div>
            </craft-action-menu>
          </craft-button-group>
        </div>
      </div>
      <div class="bar-notice">
        <div v-if="validationErrors.length > 0" class="bar-errors" role="alert">
          <p v-for="message in validationErrors" :key="message" class="bar-error">{{ message }}</p>
        </div>
        <p v-else-if="attention > 0" class="attention">
          {{ attention }} {{ attention === 1 ? "step needs" : "steps need" }} attention
        </p>
      </div>
    </div>
    <section v-if="isPaused" class="paused-banner" role="status">
      <div class="paused-banner-info">
        <craft-badge fill="warning">Paused</craft-badge>
        <span class="paused-reason">{{ pausedReason || "This pipeline is paused." }}</span>
      </div>
      <craft-button
        v-if="resumeUrl"
        type="button"
        size="small"
        class="resume-pipeline-button"
        :disabled="togglingPause"
        @click="togglePause('resume')"
      >
        {{ togglingPause ? "Resuming..." : "Resume" }}
      </craft-button>
    </section>
    <p v-if="pauseError" class="problem pause-error" role="alert">{{ pauseError }}</p>
    <RunPanel
      :mode="openRunPanel"
      :run-url="runUrl"
      :dry-run-url="dryRunUrl"
      :triggers="pipeline.triggers"
      :sites="props.sites"
      :has-agent-step="hasAgentStep"
      :custom-triggers="props.customTriggers"
    />
    <div class="body">
      <div ref="canvas" class="canvas" @mousedown="startPan" @click="onCanvasClick">
        <div class="triggers">
          <button
            v-for="(trigger, triggerIndex) in pipeline.triggers"
            :key="trigger.id"
            type="button"
            class="node trigger"
            :data-step="trigger.id"
            :class="{ active: selected === trigger.id }"
            @click="selected = trigger.id"
          >
            <span class="tile tone-trigger">
              <craft-icon :name="describeTrigger(trigger.type, props.customTriggers).icon" />
            </span>
            <span class="text">
              <span class="label">{{
                describeTrigger(trigger.type, props.customTriggers).label
              }}</span>
              <span class="about">{{
                triggerSummary(
                  trigger,
                  {
                    sections: props.sections,
                    entryTypes: props.entryTypes,
                    sites: props.sites,
                    volumes: props.volumes,
                    userGroups: props.userGroups,
                  },
                  props.customTriggers,
                )
              }}</span>
              <span class="kind">{{ trigger.handle }}</span>
            </span>
            <span
              class="status"
              role="img"
              :aria-label="
                nodeServerError('triggers', triggerIndex) ??
                triggerStatusLabel(trigger, handleCounts, props.customTriggers)
              "
              :class="`is-${nodeServerError('triggers', triggerIndex) ? 'error' : triggerStatus(trigger, handleCounts, props.customTriggers)}`"
              :title="
                nodeServerError('triggers', triggerIndex) ??
                triggerStatusLabel(trigger, handleCounts, props.customTriggers)
              "
            />
          </button>
          <button
            type="button"
            class="add-trigger"
            aria-label="Add trigger"
            title="Add trigger"
            @click="addTrigger"
          >
            <craft-icon name="plus" />
          </button>
        </div>
        <template v-for="index in slots" :key="pipeline.steps[index]?.id ?? 'end'">
          <div
            class="connector"
            :class="{ drop: dropSlot === index, 'in-loop': isInsideLoopSlot(index) }"
            @dragover.prevent="overSlot(index)"
            @dragleave="leaveSlot"
            @drop.prevent="dropAt(index)"
          >
            <span v-if="dropSlot === index" class="drop-line" />
            <span class="line" />
            <button
              type="button"
              class="add"
              :class="{ first: pipeline.steps.length === 0 }"
              :aria-label="pipeline.steps.length === 0 ? undefined : 'Add step'"
              :data-add="index"
              @click="togglePicker(index)"
            >
              <craft-icon name="plus" />
              <template v-if="pipeline.steps.length === 0">Add your first step</template>
            </button>
            <span class="line" />
            <div v-if="adding === index" class="menu" @keydown.esc="closePicker(index)">
              <input
                ref="searchInput"
                v-model="search"
                class="search"
                type="search"
                placeholder="Search steps"
                aria-label="Search steps"
              />
              <template v-for="group in allGroups" :key="group">
                <template v-if="matches.some((step) => step.group === group)">
                  <p class="group">{{ group }}</p>
                  <button
                    v-for="step in matches.filter((match) => match.group === group)"
                    :key="step.type"
                    type="button"
                    class="option"
                    @click="addStep(step.type, index)"
                  >
                    <span class="tile small" :class="`tone-${groupTone(step.group)}`">
                      <craft-icon :name="step.icon" />
                    </span>
                    <span class="text">
                      <span class="option-label">{{
                        step.type === "loopStart" ? "Loop" : step.label
                      }}</span>
                      <span class="about">{{ step.about }}</span>
                    </span>
                  </button>
                </template>
              </template>
              <p v-if="matches.length === 0" class="none">No steps match.</p>
            </div>
          </div>
          <button
            v-if="index < pipeline.steps.length"
            type="button"
            class="node"
            draggable="true"
            :data-step="pipeline.steps[index].id"
            :class="{
              active: selected === pipeline.steps[index].id,
              dragging: dragging === index,
              'is-loop-start': pipeline.steps[index].type === 'loopStart',
              'is-loop-end': pipeline.steps[index].type === 'loopEnd',
              'in-loop': isStepInLoop(index),
            }"
            @click="selected = pipeline.steps[index].id"
            @keydown="onNodeKey($event, index)"
            @dragstart="dragging = index"
            @dragend="endDrag"
          >
            <span
              class="tile"
              :class="`tone-${groupTone(describe(pipeline.steps[index].type).group)}`"
            >
              <craft-icon :name="describe(pipeline.steps[index].type).icon" />
            </span>
            <span class="text">
              <span class="label">{{ describe(pipeline.steps[index].type).label }}</span>
              <span class="about">{{ describe(pipeline.steps[index].type).about }}</span>
              <span class="kind">{{ pipeline.steps[index].handle }}</span>
            </span>
            <span
              class="status"
              role="img"
              :aria-label="nodeServerError('steps', index) ?? statusLabel(index)"
              :class="`is-${nodeServerError('steps', index) ? 'error' : statuses[index]}`"
              :title="nodeServerError('steps', index) ?? statusLabel(index)"
            />
          </button>
        </template>
      </div>
      <aside class="inspector" @keydown.esc="closeDrawer">
        <template v-if="panel">
          <header class="head">
            <span class="tile" :class="`tone-${panel.tone}`">
              <craft-icon :name="panel.icon" />
            </span>
            <span class="text">
              <h2>{{ panel.title }}</h2>
              <span class="about">{{ panel.about }}</span>
            </span>
            <button type="button" class="close" aria-label="Close" @click="closeDrawer">
              <craft-icon name="xmark" />
            </button>
          </header>
          <div class="section">
            <TriggerInspector
              v-if="selectedTrigger"
              :trigger="selectedTrigger"
              :can-remove="pipeline.triggers.length > 1"
              :server-error="selectedTriggerServerError"
              :handle-error="selectedTriggerHandleError"
              :sections="props.sections"
              :entry-types="props.entryTypes"
              :sites="props.sites"
              :volumes="props.volumes"
              :user-groups="props.userGroups"
              :custom-triggers="props.customTriggers"
              @type-change="onTriggerTypeChange"
              @remove="removeTrigger"
            />
            <StepInspector
              v-else-if="selectedStep"
              :step="selectedStep"
              :fields="fieldsFor(selectedStep)"
              :server-error="selectedStepServerError"
              :handle-error="selectedHandleError"
              :loop-error="selectedLoopError"
              :self-pipeline-error="selectedSelfPipelineError"
              :broken-refs="selectedBroken"
              :loop-partner-handle="selectedLoopPartnerHandle"
              :can-move-up="canMoveStep(pipeline.steps, selectedIndex, -1)"
              :can-move-down="canMoveStep(pipeline.steps, selectedIndex, 1)"
              :sections="props.sections"
              :entry-types="props.entryTypes"
              :sites="props.sites"
              :authors="props.authors"
              :volumes="props.volumes"
              :user-groups="props.userGroups"
              :pipelines="props.pipelines"
              :current-pipeline-id="props.id"
              :has-user-trigger="hasUserTrigger"
              :ai="props.ai"
              :ai-image="props.aiImage"
              @open-modal="activeModal = $event"
              @open-editor="editorField = $event"
              @set-run-if="setRunIf"
              @move="moveStep(selectedIndex, $event)"
              @duplicate="duplicateStep(selectedIndex)"
              @remove="removeStep"
            />
          </div>
        </template>
        <p v-else class="hint">Select a node to edit it, or press + to add a step.</p>
      </aside>
    </div>
    <FindEntriesModal
      v-if="selectedStep && selectedStep.type === 'findEntries'"
      :key="selectedStep.id"
      :open="activeModal === 'find'"
      :settings="selectedStep.settings"
      :sections="props.sections"
      :entry-types="props.entryTypes"
      :sites="props.sites"
      :authors="props.authors"
      :data-groups="activeModal === 'find' ? dataGroups : []"
      @close="activeModal = null"
      @apply="applyStepModal"
    />
    <FindUsersModal
      v-if="selectedStep && selectedStep.type === 'findUsers'"
      :key="selectedStep.id"
      :open="activeModal === 'findUsers'"
      :settings="selectedStep.settings"
      :user-groups="props.userGroups"
      :user-fields="props.userFields"
      :data-groups="activeModal === 'findUsers' ? dataGroups : []"
      @close="activeModal = null"
      @apply="applyStepModal"
    />
    <UpdateUserModal
      v-if="selectedStep && selectedStep.type === 'updateUser'"
      :key="selectedStep.id"
      :open="activeModal === 'updateUser'"
      :settings="selectedStep.settings"
      :user-groups="props.userGroups"
      :user-fields="props.userFields"
      :data-groups="activeModal === 'updateUser' ? dataGroups : []"
      :has-user-trigger="hasUserTrigger"
      @close="activeModal = null"
      @apply="applyStepModal"
    />
    <EntryStepModal
      v-if="selectedStep && isEntryWriteStep(selectedStep)"
      :key="selectedStep.id"
      :open="activeModal === 'entry'"
      :step-type="selectedStep.type as 'createEntry' | 'updateEntry'"
      :settings="selectedStep.settings"
      :sections="props.sections"
      :entry-types="props.entryTypes"
      :authors="props.authors"
      :data-groups="activeModal === 'entry' ? dataGroups : []"
      @close="activeModal = null"
      @apply="applyStepModal"
    />
    <AgentStepModal
      v-if="selectedStep && selectedStep.type === 'agent'"
      :key="selectedStep.id"
      :open="activeModal === 'agent'"
      :handle="selectedStep.handle"
      :settings="selectedStep.settings"
      :ai="props.ai"
      :data-groups="activeModal === 'agent' ? dataGroups : []"
      @close="activeModal = null"
      @apply="applyStepModal"
    />
    <AiImageStepModal
      v-if="selectedStep && selectedStep.type === 'aiImage'"
      :key="selectedStep.id"
      :open="activeModal === 'aiImage'"
      :handle="selectedStep.handle"
      :settings="selectedStep.settings"
      :ai="props.aiImage"
      :volumes="props.volumes"
      :data-groups="activeModal === 'aiImage' ? dataGroups : []"
      @close="activeModal = null"
      @apply="applyStepModal"
    />
    <HttpRequestModal
      v-if="selectedStep && selectedStep.type === 'httpRequest'"
      :key="selectedStep.id"
      :open="activeModal === 'http'"
      :handle="selectedStep.handle"
      :settings="selectedStep.settings"
      :env-vars="props.envVars"
      :test-http-url="props.testHttpUrl"
      :data-groups="activeModal === 'http' ? dataGroups : []"
      @close="activeModal = null"
      @apply="applyStepModal"
    />
    <FieldEditorModal
      :target="editorField"
      :value="selectedStep && editorField ? editorFieldValue(selectedStep, editorField.key) : ''"
      :data-groups="dataGroups"
      :has-earlier-step-outputs="hasEarlierStepOutputs"
      @close="editorField = null"
      @apply="applyFieldEditor"
    />
    <craft-visually-hidden role="status" aria-live="polite">{{
      announcement
    }}</craft-visually-hidden>
  </div>
</template>

<style scoped>
.page {
  padding: 0.5rem 1.5rem 1.5rem;
}

.bar {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  padding-block-end: 0.5rem;
}

.bar-main {
  display: grid;
  grid-template-columns: 1fr 23rem;
  align-items: center;
  gap: 1rem;
}

.bar-notice {
  display: flex;
  align-items: center;
  min-height: 1.25rem;
}

.controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 0.5rem;
}

.enabled {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  white-space: nowrap;
}

.body {
  display: grid;
  grid-template-columns: 1fr 23rem;
  gap: 1rem;
  align-items: start;
}

.canvas {
  box-sizing: border-box;
  height: 20rem;
  min-height: 20rem;
  overflow: auto;
  resize: vertical;
  cursor: grab;
  user-select: none;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 2rem 3rem;
  border: 1px solid var(--c-color-border-quiet);
  border-radius: 8px;
  background-image: radial-gradient(var(--c-color-neutral-border-normal) 1px, transparent 1px);
  background-size: 18px 18px;
}

.node {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  width: 18rem;
  padding: 0.75rem;
  text-align: start;
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: var(--c-radius-lg);
  box-shadow: var(--c-shadow-sm);
  cursor: grab;
  transition:
    box-shadow 0.15s,
    border-color 0.15s;
}

.node:hover {
  box-shadow: var(--c-shadow-md);
}

.node.trigger {
  cursor: pointer;
}

.node.active {
  border-color: var(--c-color-accent-border-loud);
  outline: 2px solid var(--c-color-focus-outline);
}

.node.dragging {
  opacity: 0.4;
}

.node.is-loop-start,
.node.is-loop-end {
  border-color: var(--c-color-violet-border-normal, var(--c-color-violet-on-quiet));
  border-style: dashed;
}

.node.in-loop {
  margin-inline-start: 1.5rem;
  border-inline-start: 3px solid var(--c-color-violet-on-quiet);
}

.connector.in-loop {
  margin-inline-start: 1.5rem;
}

.connector.in-loop .line {
  background: var(--c-color-violet-on-quiet);
}

.tile {
  display: grid;
  flex: none;
  place-items: center;
  width: 2.5rem;
  height: 2.5rem;
  --c-icon-size: 1.25rem;
  border-radius: 8px;
  color: var(--c-color-green-on-quiet, var(--c-text-quiet));
  background: var(--c-color-green-fill-quiet, var(--c-surface-quiet));
}

.tile.small {
  width: 2rem;
  height: 2rem;
  --c-icon-size: 1rem;
}

.tone-trigger {
  color: var(--c-color-amber-on-quiet);
  background: var(--c-color-amber-fill-quiet);
}

.tone-logic {
  color: var(--c-color-violet-on-quiet);
  background: var(--c-color-violet-fill-quiet);
}

.tone-entries {
  color: var(--c-color-blue-on-quiet);
  background: var(--c-color-blue-fill-quiet);
}

.tone-users {
  color: var(--c-color-green-on-quiet);
  background: var(--c-color-green-fill-quiet);
}

.tone-ai {
  color: var(--c-color-purple-on-quiet, var(--c-color-violet-on-quiet));
  background: var(--c-color-purple-fill-quiet, var(--c-color-violet-fill-quiet));
}

.tone-connect {
  color: var(--c-color-cyan-on-quiet);
  background: var(--c-color-cyan-fill-quiet);
}

.tone-system {
  color: var(--c-color-orange-on-quiet, var(--c-text-quiet));
  background: var(--c-color-orange-fill-quiet, var(--c-surface-quiet));
}

.text {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.kind,
.about {
  font-size: 0.75rem;
  color: var(--c-text-quiet);
}

.kind {
  font-family: ui-monospace, monospace;
}

.label,
.option-label {
  font-weight: 600;
}

.connector {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  width: 18rem;
  padding-block: 0.15rem;
}

.drop-line {
  position: absolute;
  top: 50%;
  width: 100%;
  height: 3px;
  background: var(--c-color-accent-border-loud);
  border-radius: 2px;
  pointer-events: none;
}

.line {
  width: 2px;
  height: 0.9rem;
  background: var(--c-color-neutral-border-normal);
}

.add,
.add-trigger {
  display: grid;
  place-items: center;
  width: 1.75rem;
  height: 1.75rem;
  color: var(--c-text-quiet);
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-neutral-border-normal);
  border-radius: 50%;
  cursor: pointer;
  opacity: 0.55;
  transition:
    opacity 0.15s,
    transform 0.15s;
}

.connector:hover .add,
.add:focus-visible,
.triggers:hover .add-trigger,
.add-trigger:focus-visible {
  opacity: 1;
  transform: scale(1.1);
}

.add.first {
  display: flex;
  gap: 0.4rem;
  align-items: center;
  width: 18rem;
  height: auto;
  padding: 0.9rem;
  justify-content: center;
  border: 2px dashed var(--c-color-neutral-border-normal);
  border-radius: var(--c-radius-lg);
  opacity: 1;
}

.menu {
  position: absolute;
  top: 100%;
  z-index: 2;
  display: flex;
  flex-direction: column;
  width: 19rem;
  max-height: 24rem;
  padding: 0.5rem;
  overflow-y: auto;
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: var(--c-radius-lg);
  box-shadow: var(--c-shadow-lg);
}

.search {
  margin-block-end: 0.25rem;
  padding: 0.45rem 0.6rem;
}

.group {
  margin: 0.5rem 0.4rem 0.2rem;
  font-size: 0.7rem;
  font-weight: 600;
  color: var(--c-text-quiet);
  text-transform: uppercase;
}

.option {
  display: flex;
  gap: 0.6rem;
  align-items: center;
  padding: 0.4rem;
  text-align: start;
  background: none;
  border: 0;
  border-radius: 6px;
  cursor: pointer;
}

.option:hover,
.option:focus-visible {
  background: var(--c-surface-sunken);
}

.none {
  margin: 0.5rem;
  color: var(--c-text-quiet);
}

.inspector {
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
  gap: 1rem;
  height: var(--editor-height, 20rem);
  min-height: 20rem;
  padding: 1rem;
  overflow: hidden;
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: var(--c-radius-lg);
  box-shadow: var(--c-shadow-sm);
}

.head {
  display: flex;
  flex: none;
  gap: 0.75rem;
  align-items: center;
}

.head .text {
  flex: 1;
}

.inspector h2 {
  margin: 0;
  font-size: 1rem;
}

.close {
  padding: 0.35rem;
  color: var(--c-text-quiet);
  background: none;
  border: 0;
  border-radius: 6px;
  cursor: pointer;
}

.close:hover {
  background: var(--c-surface-sunken);
}

.attention {
  margin: 0;
  font-size: 0.85rem;
  line-height: 1.25rem;
  color: var(--c-color-warning-on-quiet);
}

.bar-errors {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}

.bar-error {
  margin: 0;
  font-size: 0.85rem;
  line-height: 1.25rem;
  color: var(--c-color-danger-on-quiet);
}

.status {
  flex: none;
  width: 0.6rem;
  height: 0.6rem;
  margin-inline-start: auto;
  border-radius: 50%;
}

.status.is-ok {
  background: var(--c-color-success-fill-loud);
}

.status.is-setup {
  background: var(--c-color-warning-fill-loud);
}

.status.is-error {
  background: var(--c-color-danger-fill-loud);
}

.problem {
  margin: 0;
  padding: 0.5rem 0.6rem;
  font-size: 0.85rem;
  color: var(--c-color-danger-on-quiet);
  background: var(--c-color-danger-fill-quiet);
  border-radius: 6px;
}

.name.is-missing {
  border-radius: var(--c-radius-md);
  outline: 1.5px solid var(--c-color-warning-fill-loud);
}

.section {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 1rem;
  min-height: 0;
  padding: 0.25rem 0.35rem;
  margin: -0.25rem -0.35rem;
  overflow-y: auto;
}

.hint {
  color: var(--c-text-quiet);
}

.triggers {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  align-items: stretch;
  gap: 0.75rem;
}

.add-trigger {
  position: absolute;
  inset-inline-start: calc(100% + 0.5rem);
  top: 0;
  bottom: 0;
  margin-block: auto;
}

.paused-banner {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  margin-block-end: 1rem;
  padding: 0.75rem 1rem;
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: var(--c-radius-lg);
}

.paused-banner-info {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.paused-reason {
  font-size: 0.9rem;
}

.pause-error {
  margin-block: 0 1rem;
}
</style>
