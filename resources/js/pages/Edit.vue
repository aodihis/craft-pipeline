<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3";
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from "vue";
import AgentStepModal from "../components/AgentStepModal.vue";
import AiImageStepModal from "../components/AiImageStepModal.vue";
import EntryStepModal from "../components/EntryStepModal.vue";
import FindEntriesModal from "../components/FindEntriesModal.vue";
import HttpRequestModal from "../components/HttpRequestModal.vue";
import type { AiConfigOptions } from "../components/AgentStepModal.vue";
import type { EnvVarOption } from "../components/HttpRequestModal.vue";
import type {
  DataGroup,
  EntryTypeOption,
  Option,
  SectionOption,
} from "../components/EntryStepModal.vue";

type TriggerType =
  | "entryCreated"
  | "entrySaved"
  | "entryRemoved"
  | "assetSaved"
  | "schedule"
  | "manual";

type ScheduleFrequency = "once" | "hourly" | "daily" | "weekly" | "monthly" | "cron";

interface TriggerSettings {
  sections: number[];
  entryTypes: number[];
  sites: number[];
  volumes: number[];
  changedFields: string[];
  frequency: ScheduleFrequency;
  runAt: string;
  time: string;
  dayOfWeek: number;
  dayOfMonth: number;
  cron: string;
}

interface Trigger {
  id: string;
  savedId: number | null;
  handle: string;
  type: TriggerType;
  settings: TriggerSettings;
}

interface SavedTrigger {
  id?: number | null;
  handle?: string;
  type: TriggerType;
  settings?: Partial<TriggerSettings>;
}

interface SavedStep {
  handle: string;
  type: string;
  settings?: Record<string, unknown>;
}

interface SavedPipeline {
  id: number;
  name: string;
  enabled: boolean;
  pausedAt?: string | null;
  pausedReason?: string | null;
  triggers: SavedTrigger[];
  steps: SavedStep[];
}

interface DryRunStep {
  handle: string;
  status: string | null;
  input: Record<string, unknown> | null;
  output: Record<string, unknown> | null;
  error: string | null;
  tokens: number | null;
  durationMs: number | null;
}

interface DryRunResult {
  id: number;
  status: string;
  dryRun: boolean;
  error: string | null;
  steps: DryRunStep[];
}

interface TriggerDefinition {
  value: TriggerType;
  label: string;
  icon: string;
}

interface Step {
  id: string;
  type: string;
  handle: string;
  settings: Record<string, unknown>;
}

interface Field {
  key: string;
  label: string;
  plain?: boolean;
  optional?: boolean;
  editor?: "expression" | "template";
  options?: { value: string; label: string }[];
  help?: string;
}

interface EditorTarget {
  key: string;
  label: string;
  editor: "expression" | "template";
}

interface StepType {
  type: string;
  label: string;
  icon: string;
  group: string;
  about: string;
}

interface CustomStepDefinition {
  type: string;
  label: string;
  icon?: string;
  group?: string;
  about?: string;
  fields?: Field[];
  outputs?: string[];
}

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
    envVars?: EnvVarOption[];
    ai?: AiConfigOptions;
    aiImage?: AiConfigOptions;
    customSteps?: CustomStepDefinition[];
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
    envVars: () => [],
    ai: () => ({ defaultProvider: null, defaultModel: null, providers: [] }),
    aiImage: () => ({ defaultProvider: null, defaultModel: null, providers: [] }),
    customSteps: () => [],
  },
);

const triggers: TriggerDefinition[] = [
  { value: "entryCreated", label: "Entry created", icon: "bolt" },
  { value: "entrySaved", label: "Entry saved", icon: "bolt" },
  { value: "entryRemoved", label: "Entry removed", icon: "trash" },
  { value: "assetSaved", label: "Asset saved", icon: "image" },
  { value: "schedule", label: "Schedule", icon: "clock" },
  { value: "manual", label: "Manual", icon: "hand" },
];

const scheduleFrequencies: { value: ScheduleFrequency; label: string }[] = [
  { value: "once", label: "Once at date and time" },
  { value: "hourly", label: "Every hour" },
  { value: "daily", label: "Every day" },
  { value: "weekly", label: "Every week" },
  { value: "monthly", label: "Every month" },
  { value: "cron", label: "Custom cron" },
];

const weekdays = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];

const stepTypes: StepType[] = [
  {
    type: "continueIf",
    label: "Continue if",
    icon: "code-branch",
    group: "Logic",
    about: "Stop unless a check passes",
  },
  {
    type: "loopStart",
    label: "Loop start",
    icon: "repeat",
    group: "Logic",
    about: "Repeat steps for each item",
  },
  {
    type: "loopEnd",
    label: "Loop end",
    icon: "repeat",
    group: "Logic",
    about: "End of loop",
  },
  {
    type: "transform",
    label: "Transform",
    icon: "wand-magic-sparkles",
    group: "Logic",
    about: "Build a value with Twig",
  },
  {
    type: "findEntries",
    label: "Find entries",
    icon: "magnifying-glass",
    group: "Entries",
    about: "Look up entries to use",
  },
  {
    type: "createEntry",
    label: "Create entry",
    icon: "plus",
    group: "Entries",
    about: "Write a new draft entry",
  },
  {
    type: "updateEntry",
    label: "Update entry",
    icon: "database",
    group: "Entries",
    about: "Change an existing entry",
  },
  {
    type: "deleteEntry",
    label: "Delete entry",
    icon: "trash",
    group: "Entries",
    about: "Trash or delete an entry",
  },
  {
    type: "updateAsset",
    label: "Update asset",
    icon: "image",
    group: "Entries",
    about: "Update asset title, alt text, or fields",
  },
  {
    type: "agent",
    label: "AI text",
    icon: "robot",
    group: "AI",
    about: "Generate text or JSON with AI",
  },
  {
    type: "aiImage",
    label: "AI image",
    icon: "image",
    group: "AI",
    about: "Generate an image and save as an asset",
  },
  {
    type: "httpRequest",
    label: "HTTP request",
    icon: "globe",
    group: "Connect",
    about: "Call another service",
  },
  {
    type: "sendEmail",
    label: "Send email",
    icon: "envelope",
    group: "Connect",
    about: "Email someone",
  },
];

const groups = ["Logic", "Entries", "AI", "Connect"];

const outputsByType: Record<string, string[]> = {
  continueIf: ["passed"],
  loopStart: ["items", "count"],
  loopEnd: ["iterations", "skipped"],
  findEntries: ["entries", "ids", "count"],
  createEntry: ["entryId", "draftId"],
  updateEntry: ["entryId", "draftId"],
  deleteEntry: ["entryId", "hardDelete", "deleted"],
  updateAsset: ["assetId", "title", "alt", "filename", "url"],
  agent: ["text"],
  aiImage: ["assetId", "filename", "volume", "folder", "url"],
  httpRequest: ["status", "headers", "body"],
};

const fieldsByType: Record<string, Field[]> = {
  continueIf: [
    {
      key: "expression",
      label: "Expression",
      editor: "expression",
      help: "Twig expression (e.g. entry_saved.data.entry.title != '') or full Twig template returning true/1.",
    },
  ],
  loopStart: [
    {
      key: "items",
      label: "Items",
      editor: "expression",
      help: "Twig expression returning a list (e.g. find_entries.data.entries or 1..5).",
    },
    {
      key: "maxIterations",
      label: "Max iterations",
      plain: true,
      optional: true,
      help: "Safety limit on iterations (default 100).",
    },
  ],
  loopEnd: [],
  transform: [
    {
      key: "value",
      label: "Value",
      editor: "template",
      help: 'Twig template, e.g. {{ entry_saved.data.entry.title|upper }} or {"title": "{{ entry_saved.data.entry.title|e(\'js\') }}"}',
    },
    {
      key: "outputFormat",
      label: "Output format",
      plain: true,
      optional: true,
      options: [
        { value: "text", label: "Text" },
        { value: "json", label: "JSON" },
      ],
      help: "Text is exposed as <handle>.data. JSON is parsed so later steps can read <handle>.data.<key> or loop over <handle>.data.",
    },
  ],
  findEntries: [],
  createEntry: [],
  updateEntry: [],
  deleteEntry: [
    {
      key: "entry",
      label: "Entry ID",
      optional: true,
      editor: "template",
      help: "Entry ID or Twig expression. Leave blank to target the triggering entry.",
    },
    {
      key: "hardDelete",
      label: "Deletion mode",
      plain: true,
      optional: true,
      options: [
        { value: "", label: "Soft delete (trash)" },
        { value: "1", label: "Permanent delete" },
      ],
    },
  ],
  updateAsset: [
    {
      key: "asset",
      label: "Asset ID",
      optional: true,
      editor: "template",
      help: "Asset ID or Twig expression. Leave blank on Asset saved triggers to update the triggering asset.",
    },
    {
      key: "title",
      label: "Title",
      optional: true,
      editor: "template",
      help: "Optional Twig template for the asset title.",
    },
    {
      key: "alt",
      label: "Alt text",
      optional: true,
      editor: "template",
      help: "Optional Twig template for the asset alt text.",
    },
  ],
  agent: [],
  aiImage: [],
  httpRequest: [],
  sendEmail: [
    {
      key: "to",
      label: "To",
      help: "Separate multiple addresses with commas. Supports Twig.",
    },
    {
      key: "cc",
      label: "CC",
      optional: true,
      help: "Separate multiple addresses with commas. Supports Twig.",
    },
    {
      key: "bcc",
      label: "BCC",
      optional: true,
      help: "Separate multiple addresses with commas. Supports Twig.",
    },
    { key: "subject", label: "Subject" },
    { key: "body", label: "Body", optional: true, editor: "template" },
  ],
};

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

const reservedHandles = new Set(["loop", "true", "false", "null"]);

/**
 * Returns the default snake_case handle for a trigger type.
 */
function defaultTriggerHandle(type: TriggerType): string {
  switch (type) {
    case "entryCreated":
      return "entry_created";
    case "entrySaved":
      return "entry_saved";
    case "entryRemoved":
      return "entry_removed";
    case "assetSaved":
      return "asset_saved";
    case "schedule":
      return "schedule";
    case "manual":
      return "manual";
  }
}

/**
 * Returns a unique node handle by appending _2, _3, etc. only when already taken.
 */
function uniqueNodeHandle(base: string, used: Set<string>): string {
  let handle = base;
  let number = 1;

  while (used.has(handle)) {
    number++;
    handle = `${base}_${number}`;
  }

  return handle;
}

/**
 * Creates a trigger with a unique ID, handle and default settings.
 */
function createTrigger(
  type: TriggerType = "manual",
  savedId: number | null = null,
  settings?: Partial<TriggerSettings>,
  handle?: string,
): Trigger {
  return {
    id: crypto.randomUUID(),
    savedId,
    handle: handle && handle.trim() !== "" ? handle : defaultTriggerHandle(type),
    type,
    settings: {
      sections: [...(settings?.sections ?? [])],
      entryTypes: [...(settings?.entryTypes ?? [])],
      sites: [...(settings?.sites ?? [])],
      volumes: [...(settings?.volumes ?? [])],
      changedFields: [...(settings?.changedFields ?? [])],
      frequency: settings?.frequency ?? "once",
      runAt: settings?.runAt ?? "",
      time: settings?.time ?? "09:00",
      dayOfWeek: settings?.dayOfWeek ?? 1,
      dayOfMonth: settings?.dayOfMonth ?? 1,
      cron: settings?.cron ?? "",
    },
  };
}

const initialUsedHandles = new Set<string>(
  (props.pipeline?.steps ?? []).map((step) => step.handle),
);

const initialTriggers: Trigger[] =
  props.pipeline && props.pipeline.triggers.length > 0
    ? props.pipeline.triggers.map((trigger) => {
        const handle =
          trigger.handle && trigger.handle.trim() !== ""
            ? trigger.handle
            : uniqueNodeHandle(defaultTriggerHandle(trigger.type), initialUsedHandles);

        initialUsedHandles.add(handle);

        return createTrigger(trigger.type, trigger.id ?? null, trigger.settings, handle);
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
const dryRunEntryId = ref("");
const dryRunTriggerHandle = ref("");
const dryRunSiteId = ref("");
const dryRunSkipAi = ref(false);
const dryRunning = ref(false);
const dryRunError = ref<string | null>(null);
const dryRunResult = ref<DryRunResult | null>(null);
const runNowEntryId = ref("");
const runNowTriggerHandle = ref("");
const runNowSiteId = ref("");
const runningNow = ref(false);
const runNowError = ref<string | null>(null);
const runNowQueuedId = ref<number | null>(null);

const manualTriggers = computed(() =>
  pipeline.triggers.filter((trigger) => trigger.type === "manual"),
);

const hasManualTrigger = computed(() => manualTriggers.value.length > 0);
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
const filterModal = ref<"sections" | "entryTypes" | null>(null);
const filterSearch = ref("");
const draftFilterIds = ref<number[]>([]);
const entryModalOpen = ref(false);
const findModalOpen = ref(false);
const agentModalOpen = ref(false);
const aiImageModalOpen = ref(false);
const httpModalOpen = ref(false);
const editorField = ref<EditorTarget | null>(null);
const editorDraft = ref("");

const selectedTriggerIndex = computed(() =>
  pipeline.triggers.findIndex((trigger) => trigger.id === selected.value),
);

const selectedTrigger = computed(() =>
  selectedTriggerIndex.value >= 0 ? pipeline.triggers[selectedTriggerIndex.value] : undefined,
);

const modalOptions = computed(() => {
  if (!selectedTrigger.value || !filterModal.value) {
    return [];
  }

  const source =
    filterModal.value === "sections"
      ? selectableTriggerSections(selectedTrigger.value)
      : availableEntryTypes(selectedTrigger.value);

  const query = filterSearch.value.trim().toLowerCase();

  return query === ""
    ? source
    : source.filter((option) => option.name.toLowerCase().includes(query));
});

const panel = computed(() => {
  if (selectedTrigger.value) {
    const info = describeTrigger(selectedTrigger.value.type);

    return {
      title: info.label,
      about: "Starts the pipeline",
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

const invalidLoopIndices = computed<Set<number>>(() => {
  const invalid = new Set<number>();
  let openStart: number | null = null;

  for (let index = 0; index < pipeline.steps.length; index++) {
    const type = pipeline.steps[index].type;

    if (type === "loopStart") {
      if (openStart !== null) {
        invalid.add(index);
      } else {
        openStart = index;
      }
    } else if (type === "loopEnd") {
      if (openStart === null) {
        invalid.add(index);
      } else {
        openStart = null;
      }
    }
  }

  if (openStart !== null) {
    invalid.add(openStart);
  }

  return invalid;
});

const loopSlotInside = computed<boolean[]>(() => {
  const flags: boolean[] = [];
  let depth = 0;

  for (let slot = 0; slot <= pipeline.steps.length; slot++) {
    flags.push(depth > 0);

    if (slot < pipeline.steps.length) {
      const type = pipeline.steps[slot].type;

      if (type === "loopStart") {
        depth++;
      } else if (type === "loopEnd" && depth > 0) {
        depth--;
      }
    }
  }

  return flags;
});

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
      brokenRefs(step, index).length > 0
    ) {
      return "error";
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
      const section = createEntrySection(step);
      const entryType = createEntryType(step);

      if (!section || !entryType) {
        return "setup";
      }

      return entryType.hasTitleField !== false && !hasSettingValue(step, "title") ? "setup" : "ok";
    }

    return fieldsFor(step).some((field) => !field.optional && !hasSettingValue(step, field.key))
      ? "setup"
      : "ok";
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

const isNameMissing = computed(() => pipeline.name.trim() === "");

const saveDisabledReason = computed(() => {
  if (saving.value) {
    return null;
  }

  if (isNameMissing.value) {
    return "Enter a pipeline name";
  }

  if (!pipeline.triggers.every((trigger) => triggerStatus(trigger) === "ok")) {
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
    pipeline.triggers.every((trigger) => triggerStatus(trigger) === "ok"),
);

/**
 * Returns whether a required step field is missing or invalid.
 */
function isFieldMissing(step: Step, field: Field): boolean {
  if (
    step.type === "loopStart" &&
    field.key === "maxIterations" &&
    hasSettingValue(step, field.key)
  ) {
    const raw = String(step.settings.maxIterations).trim();

    return !/^\d+$/.test(raw) || Number(raw) <= 0;
  }

  return !field.optional && !hasSettingValue(step, field.key);
}

/**
 * Returns whether a Find entries step has a missing or invalid limit.
 */
function isFindEntriesLimitMissing(step: Step): boolean {
  const limit = Number(step.settings.limit);

  return !Number.isInteger(limit) || limit <= 0;
}

/**
 * Returns whether a Create entry step requires a title and does not have one yet.
 */
function isCreateEntryTitleMissing(step: Step): boolean {
  if (step.type !== "createEntry") {
    return false;
  }

  const entryType = createEntryType(step);

  return entryType !== null && entryType.hasTitleField !== false && !hasSettingValue(step, "title");
}

/**
 * Returns sections eligible for a trigger (excluding Single sections for entryCreated).
 */
function selectableTriggerSections(trigger: Trigger): SectionOption[] {
  return trigger.type === "entryCreated"
    ? props.sections.filter((section) => section.type !== "single")
    : props.sections;
}

/**
 * Updates default handles and removes Single sections when a trigger changes type.
 */
function onTriggerTypeChange(trigger: Trigger): void {
  if (/^(entry_created|entry_saved|entry_removed|schedule|manual)(_\d+)?$/.test(trigger.handle)) {
    trigger.handle = uniqueNodeHandle(
      defaultTriggerHandle(trigger.type),
      usedNodeHandles(trigger.id),
    );
  }

  if (trigger.type !== "entryCreated") {
    return;
  }

  const allowed = new Set(selectableTriggerSections(trigger).map((section) => section.id));
  const filtered = trigger.settings.sections.filter((id) => allowed.has(id));

  if (filtered.length !== trigger.settings.sections.length) {
    trigger.settings.sections = filtered;

    const validTypes = new Set(availableEntryTypes(trigger).map((type) => type.id));

    trigger.settings.entryTypes = trigger.settings.entryTypes.filter((id) => validTypes.has(id));
  }
}

const selectedTriggerHandleError = computed(() =>
  selectedTrigger.value ? handleError(selectedTrigger.value) : null,
);

const selectedHandleError = computed(() =>
  selectedStep.value ? handleError(selectedStep.value) : null,
);

const selectedBroken = computed(() =>
  selectedStep.value ? brokenRefs(selectedStep.value, selectedIndex.value) : [],
);

/**
 * Extracts top-level property names from either a standard JSON Schema object or shorthand field map.
 */
function agentSchemaKeys(schema: unknown): string[] {
  if (!schema || typeof schema !== "object" || Array.isArray(schema)) {
    return [];
  }

  const record = schema as Record<string, unknown>;
  const properties = record.properties;

  if (properties && typeof properties === "object" && !Array.isArray(properties)) {
    return Object.keys(properties);
  }

  return Object.keys(record);
}

/**
 * Recursively collects nested dot-paths from a JSON Schema object under a prefix.
 */
function schemaPropertyPaths(schema: unknown, prefix: string, depth = 0): string[] {
  if (!schema || typeof schema !== "object" || Array.isArray(schema) || depth > 4) {
    return [];
  }

  const record = schema as Record<string, unknown>;
  const properties = record.properties;

  if (!properties || typeof properties !== "object" || Array.isArray(properties)) {
    return [];
  }

  const paths: string[] = [];

  for (const [key, def] of Object.entries(properties as Record<string, unknown>)) {
    const path = `${prefix}.${key}`;

    paths.push(path);
    paths.push(...schemaPropertyPaths(def, path, depth + 1));
  }

  return paths;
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

    if (!isEntryTrigger(trigger.type)) {
      return {
        label: `Trigger (${trigger.handle})`,
        paths: basePaths,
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
  filterModal.value = null;
  entryModalOpen.value = false;
  findModalOpen.value = false;
  agentModalOpen.value = false;
  aiImageModalOpen.value = false;
  httpModalOpen.value = false;
  editorField.value = null;
});

const matches = computed(() => {
  const query = search.value.trim().toLowerCase();
  const insideLoop = adding.value !== null && isInsideLoopSlot(adding.value);

  return allStepTypes.value.filter((step) => {
    if (step.type === "loopEnd") {
      return false;
    }

    if (insideLoop && step.type === "loopStart") {
      return false;
    }

    return step.label.toLowerCase().includes(query);
  });
});

const slots = computed(() =>
  Array.from({ length: pipeline.steps.length + 1 }, (_, index) => index),
);

const selectedStep = computed(() => pipeline.steps.find((step) => step.id === selected.value));

const selectedIndex = computed(() =>
  pipeline.steps.findIndex((step) => step.id === selected.value),
);

/**
 * Returns the display details of a trigger type.
 */
function describeTrigger(type: TriggerType): TriggerDefinition {
  return triggers.find((trigger) => trigger.value === type) ?? triggers[0];
}

/**
 * Returns whether a trigger type listens to entry events.
 */
function isEntryTrigger(type: TriggerType): boolean {
  return type === "entryCreated" || type === "entrySaved" || type === "entryRemoved";
}

/**
 * Returns entry types belonging to the trigger's selected sections.
 */
function availableEntryTypes(trigger: Trigger): EntryTypeOption[] {
  const allowedIds = new Set(
    props.sections
      .filter((section) => trigger.settings.sections.includes(section.id))
      .flatMap((section) => section.entryTypeIds ?? []),
  );

  return props.entryTypes.filter((entryType) => allowedIds.has(entryType.id));
}

/**
 * Returns a short human-readable summary of a trigger's settings.
 */
function triggerSummary(trigger: Trigger): string {
  if (trigger.type === "manual") {
    return "Run now";
  }

  if (trigger.type === "assetSaved") {
    return trigger.settings.volumes.length > 0
      ? selectedNames(trigger.settings.volumes, props.volumes)
      : "All volumes";
  }

  if (isEntryTrigger(trigger.type)) {
    if (trigger.settings.sections.length === 0) {
      return "Select a section";
    }

    const parts = [
      selectedNames(trigger.settings.sections, props.sections),
      selectedNames(trigger.settings.entryTypes, props.entryTypes),
      selectedNames(trigger.settings.sites, props.sites),
    ].filter((part) => part !== "");

    return parts.join(" · ");
  }

  const { frequency, runAt, time, dayOfWeek, dayOfMonth, cron } = trigger.settings;

  if (frequency === "once") {
    return runAt.trim() !== "" ? runAt.replace("T", " ") : "Pick date and time";
  }

  if (frequency === "hourly") {
    return "Every hour";
  }

  if (frequency === "daily") {
    return time.trim() !== "" ? `Daily at ${time}` : "Pick a time";
  }

  if (frequency === "weekly") {
    return time.trim() !== "" ? `Weekly on ${weekdays[dayOfWeek]} at ${time}` : "Pick a time";
  }

  if (frequency === "monthly") {
    return isValidDayOfMonth(dayOfMonth) && time.trim() !== ""
      ? `Monthly on day ${dayOfMonth} at ${time}`
      : "Pick day and time";
  }

  return cron.trim() !== "" ? cron.trim() : "Enter cron expression";
}

/**
 * Returns whether a day of month is an integer from 1 to 31.
 */
function isValidDayOfMonth(day: number): boolean {
  return Number.isInteger(day) && day >= 1 && day <= 31;
}

/**
 * Resolves selected option IDs into option objects for display.
 */
function selectedOptions(ids: number[], options: Option[]): Option[] {
  return ids.map(
    (id) => options.find((option) => option.id === id) ?? { id, name: `#${id}`, handle: "" },
  );
}

/**
 * Resolves selected option IDs into a comma-separated label list.
 */
function selectedNames(ids: number[], options: Option[]): string {
  return selectedOptions(ids, options)
    .map((option) => option.name)
    .join(", ");
}

/**
 * Returns whether a trigger is ready, needs setup, or has an invalid handle.
 */
function triggerStatus(trigger: Trigger): "ok" | "setup" | "error" {
  if (handleError(trigger)) {
    return "error";
  }

  if (trigger.type === "assetSaved") {
    return trigger.settings.volumes.length > 0
      ? selectedNames(trigger.settings.volumes, props.volumes)
      : "All volumes";
  }

  if (isEntryTrigger(trigger.type)) {
    return trigger.settings.sections.length > 0 ? "ok" : "setup";
  }

  if (trigger.type !== "schedule") {
    return "ok";
  }

  const { frequency, runAt, time, dayOfMonth, cron } = trigger.settings;

  if (frequency === "once") {
    return runAt.trim() !== "" ? "ok" : "setup";
  }

  if (frequency === "hourly") {
    return "ok";
  }

  if (frequency === "monthly") {
    return isValidDayOfMonth(dayOfMonth) && time.trim() !== "" ? "ok" : "setup";
  }

  if (frequency === "cron") {
    return cron.trim() !== "" ? "ok" : "setup";
  }

  return time.trim() !== "" ? "ok" : "setup";
}

/**
 * Returns the status text of a trigger node.
 */
function triggerStatusLabel(trigger: Trigger): string {
  const status = triggerStatus(trigger);

  if (status === "error") {
    return "Invalid handle";
  }

  return status === "ok" ? "Ready" : "Needs setup";
}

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
function clearSites(trigger: Trigger, event: Event): void {
  trigger.settings.sites = [];
  (event.target as HTMLInputElement).checked = true;
}

/**
 * Clears the volume filter so an Asset saved trigger matches all volumes.
 */
function clearVolumes(trigger: Trigger, event: Event): void {
  trigger.settings.volumes = [];
  (event.target as HTMLInputElement).checked = true;
}

/**
 * Opens the section or entry type picker modal with a draft copy of current selections.
 */
function openFilterModal(kind: "sections" | "entryTypes"): void {
  if (!selectedTrigger.value) {
    return;
  }

  filterModal.value = kind;
  filterSearch.value = "";
  draftFilterIds.value = [...selectedTrigger.value.settings[kind]];
}

/**
 * Clears the draft entry type filter back to all and keeps the "All" checkbox checked.
 */
function clearDraftFilter(event: Event): void {
  draftFilterIds.value = [];
  (event.target as HTMLInputElement).checked = true;
}

/**
 * Commits the modal's draft selection to the selected trigger.
 */
function applyFilterModal(): void {
  if (!selectedTrigger.value || !filterModal.value) {
    return;
  }

  if (filterModal.value === "sections") {
    const previous = selectedTrigger.value.settings.sections;
    const next = [...draftFilterIds.value];
    const keptAllPrevious = previous.every((id) => next.includes(id));

    selectedTrigger.value.settings.sections = next;

    if (!keptAllPrevious || next.length === 0) {
      selectedTrigger.value.settings.entryTypes = [];
    }
  } else {
    selectedTrigger.value.settings.entryTypes = [...draftFilterIds.value];
  }

  filterModal.value = null;
}

/**
 * Adds a new trigger to the pipeline and selects it.
 */
function addTrigger(): void {
  const handle = uniqueNodeHandle("manual", usedNodeHandles());
  const trigger = createTrigger("manual", null, undefined, handle);

  pipeline.triggers.push(trigger);
  selected.value = trigger.id;
  void focusAfterRender(`[data-step="${trigger.id}"]`);
}

/**
 * Removes a trigger while keeping at least one on the pipeline.
 */
function removeTrigger(id: string): void {
  const index = pipeline.triggers.findIndex((trigger) => trigger.id === id);

  if (index === -1 || pipeline.triggers.length <= 1) {
    return;
  }

  pipeline.triggers.splice(index, 1);
  selected.value = null;
}

/**
 * Converts a step group name into a safe CSS tone suffix.
 */
function groupTone(group: string): string {
  return group
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");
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
 * Returns the settings fields of a step.
 */
function fieldsFor(step: Step): Field[] {
  return allFieldsByType.value[step.type] ?? [];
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
 * Returns why a node's handle cannot be used, or null when it can.
 */
function handleError(node: { id: string; handle: string }): string | null {
  if (!/^[A-Za-z_]\w*$/.test(node.handle)) {
    return "A handle needs letters, numbers and underscores, and cannot start with a number.";
  }

  if (reservedHandles.has(node.handle.toLowerCase())) {
    return `"${node.handle}" is reserved and cannot be used as a handle.`;
  }

  return (handleCounts.value.get(node.handle) ?? 0) > 1
    ? "Another trigger or step already uses this handle."
    : null;
}

/**
 * Returns the status text of a step node.
 */
function statusLabel(index: number): string {
  const status = statuses.value[index];

  if (status === "error") {
    if (handleError(pipeline.steps[index])) {
      return "Invalid handle";
    }

    return invalidLoopIndices.value.has(index) ? "Unpaired loop" : "Broken reference";
  }

  return status === "ok" ? "Ready" : "Needs setup";
}

/**
 * Returns the nearest ancestor that scrolls, or the document when none does.
 */
function scroller(element: HTMLElement): HTMLElement {
  for (let parent = element.parentElement; parent; parent = parent.parentElement) {
    if (/auto|scroll|overlay/.test(getComputedStyle(parent).overflowY)) {
      return parent;
    }
  }

  return document.documentElement;
}

/**
 * Sizes the canvas to the space left below it so nothing around it scrolls, and again when the window resizes if the user has not set the height.
 */
function fitCanvas(): void {
  const element = canvas.value;

  if (!element) {
    return;
  }

  const parent = scroller(element);

  const bottom =
    parent === document.documentElement
      ? window.innerHeight
      : parent.getBoundingClientRect().bottom;

  const space = bottom - element.getBoundingClientRect().top - 24;

  element.style.height = `${Math.max(space, 320)}px`;

  const overflow = parent.scrollHeight - parent.clientHeight;

  if (overflow > 0) {
    element.style.height = `${Math.max(space - overflow, 320)}px`;
  }

  fit.height = element.style.height;
  element.parentElement?.style.setProperty("--editor-height", element.style.height);
}

/**
 * Fits the canvas again on a window resize, unless the user has set its height by hand.
 */
function refitCanvas(): void {
  if (canvas.value?.style.height === fit.height) {
    fitCanvas();
  }
}

const fit = { height: "" };

const pan = { active: false, moved: false, x: 0, y: 0, left: 0, top: 0 };

/**
 * Starts panning the canvas when a drag begins on empty space.
 */
function startPan(event: MouseEvent): void {
  if (!(event.target instanceof Element) || !canvas.value || event.button !== 0) {
    return;
  }

  const rect = canvas.value.getBoundingClientRect();

  if (
    canvas.value.clientWidth > 0 &&
    canvas.value.clientHeight > 0 &&
    (event.clientX >= rect.left + canvas.value.clientWidth ||
      event.clientY >= rect.top + canvas.value.clientHeight)
  ) {
    return;
  }

  if (!event.target.closest("button, .menu")) {
    Object.assign(pan, {
      active: true,
      moved: false,
      x: event.clientX,
      y: event.clientY,
      left: canvas.value.scrollLeft,
      top: canvas.value.scrollTop,
    });
  }
}

/**
 * Scrolls the canvas by how far the pointer has moved since the pan started.
 */
function movePan(event: MouseEvent): void {
  if (pan.active && canvas.value) {
    const dx = event.clientX - pan.x;
    const dy = event.clientY - pan.y;

    pan.moved = pan.moved || Math.abs(dx) + Math.abs(dy) > 3;
    canvas.value.scrollLeft = pan.left - dx;
    canvas.value.scrollTop = pan.top - dy;
  }
}

/**
 * Ends the pan.
 */
function endPan(): void {
  pan.active = false;
}

/**
 * Clears the selection when empty canvas is clicked, unless the click ended a pan.
 */
function onCanvasClick(event: MouseEvent): void {
  if (event.target === event.currentTarget && !pan.moved) {
    selected.value = null;
  }

  pan.moved = false;
}

/**
 * Closes the step picker when a click lands outside it and its "+" buttons.
 */
function closeOnOutsideClick(event: MouseEvent): void {
  if (
    adding.value !== null &&
    (!(event.target instanceof Element) || !event.target.closest(".menu, .add"))
  ) {
    adding.value = null;
  }
}

onMounted(() => {
  document.addEventListener("click", closeOnOutsideClick);
  document.addEventListener("mousemove", movePan);
  document.addEventListener("mouseup", endPan);
  window.addEventListener("blur", endPan);
  window.addEventListener("resize", refitCanvas);
  fitCanvas();
});

onBeforeUnmount(() => {
  document.removeEventListener("click", closeOnOutsideClick);
  document.removeEventListener("mousemove", movePan);
  document.removeEventListener("mouseup", endPan);
  window.removeEventListener("blur", endPan);
  window.removeEventListener("resize", refitCanvas);
});

/**
 * Returns whether a step setting has a non-empty value.
 */
function hasSettingValue(step: Step, key: string): boolean {
  const value = step.settings[key];

  if (typeof value === "string") {
    return value.trim() !== "";
  }

  return value !== undefined && value !== null;
}

/**
 * Reads a step setting as a string for a text input.
 */
function stringSetting(step: Step, key: string): string {
  const value = step.settings[key];

  if (typeof value === "string") {
    return value;
  }

  return typeof value === "number" ? String(value) : "";
}

/**
 * Formats a variable path as a raw Twig expression or wrapped template token.
 */
function formatToken(path: string, isExpression: boolean): string {
  return isExpression ? path : `{{ ${path} }}`;
}

/**
 * Returns the inline help text for a step field.
 */
function fieldHelpText(field: Field): string | undefined {
  if (field.help) {
    return field.help;
  }

  return field.plain
    ? undefined
    : "Supports Twig, e.g. {{ entry_saved.data.entry.title }} or {{ manual.type }}.";
}

/**
 * Returns whether a step creates or updates Craft entries.
 */
function isEntryWriteStep(step: Step): boolean {
  return step.type === "createEntry" || step.type === "updateEntry";
}

/**
 * Formats the save mode and status summary for an entry write step.
 */
function entrySaveSummary(step: Step): string {
  const mode = step.settings.publish === true ? "Live" : "Draft";

  if (step.settings.enabled === true) {
    return `${mode} · Enabled`;
  }

  if (step.settings.enabled === false) {
    return `${mode} · Disabled`;
  }

  return step.type === "createEntry" ? `${mode} · Enabled` : `${mode} · Keep status`;
}

/**
 * Finds an option by numeric ID or string handle.
 */
function findOptionByRef<T extends Option>(options: T[], value: unknown): T | null {
  if (value === null || value === undefined || value === "") {
    return null;
  }

  const numeric = typeof value === "number" ? value : Number(value);

  if (Number.isInteger(numeric) && numeric > 0) {
    return options.find((option) => option.id === numeric) ?? null;
  }

  return typeof value === "string"
    ? (options.find((option) => option.handle === value) ?? null)
    : null;
}

/**
 * Returns the selected section option for an entry write step.
 */
function createEntrySection(step: Step): SectionOption | null {
  const section = findOptionByRef(props.sections, step.settings.section);

  if (step.type === "createEntry" && section?.type === "single") {
    return null;
  }

  return section;
}

/**
 * Returns the entry types available for an entry write step's selected section.
 */
function createEntryAvailableTypes(step: Step): EntryTypeOption[] {
  const section = createEntrySection(step);

  if (!section) {
    return [];
  }

  const allowedIds = new Set(section.entryTypeIds ?? []);

  return props.entryTypes.filter((entryType) => allowedIds.has(entryType.id));
}

/**
 * Returns the selected entry type option for an entry write step.
 */
function createEntryType(step: Step): EntryTypeOption | null {
  return findOptionByRef(createEntryAvailableTypes(step), step.settings.entryType);
}

/**
 * Returns the selected author option for a Create entry step, or null when unset.
 */
function createEntryAuthor(step: Step): Option | null {
  return findOptionByRef(props.authors, step.settings.authorId);
}

/**
 * Returns the handles of mapped custom fields on an entry write step.
 */
function mappedFieldHandles(step: Step): string[] {
  const fields = step.settings.fields;

  return fields && typeof fields === "object" && !Array.isArray(fields)
    ? Object.keys(fields as Record<string, unknown>)
    : [];
}

/**
 * Resolves a plural or singular option setting into a comma-separated label list.
 */
function findScopeSummary<T extends Option>(
  options: T[],
  plural: unknown,
  singular: unknown,
  allLabel: string,
): string {
  let raw: unknown[] = [];

  if (Array.isArray(plural) && plural.length > 0) {
    raw = plural;
  } else if (singular) {
    raw = [singular];
  }

  if (raw.length === 0) {
    return allLabel;
  }

  return raw.map((item) => findOptionByRef(options, item)?.name ?? String(item)).join(", ");
}

/**
 * Returns a short summary of active filters on a Find entries step.
 */
function findFiltersSummary(step: Step): string {
  if (typeof step.settings.criteriaTwig === "string" && step.settings.criteriaTwig.trim() !== "") {
    return "Twig array";
  }

  const criteria = step.settings.criteria;

  if (criteria && typeof criteria === "object" && !Array.isArray(criteria)) {
    const count = Object.keys(criteria).length;

    return count > 0 ? `${count} ${count === 1 ? "filter" : "filters"}` : "None";
  }

  return "None";
}

/**
 * Returns a short summary of the provider selected on an AI step.
 */
function aiProviderSummary(step: Step, config: AiConfigOptions): string {
  const provider = stringSetting(step, "provider").trim();

  if (provider !== "") {
    return provider;
  }

  return config.defaultProvider ? `Craft default (${config.defaultProvider})` : "Craft default";
}

/**
 * Returns a short summary of the model selected on an Agent step.
 */
function agentModelSummary(step: Step): string {
  const model = stringSetting(step, "model").trim();

  if (model !== "") {
    return model;
  }

  if (stringSetting(step, "provider").trim() === "" && props.ai.defaultModel) {
    return `Craft default (${props.ai.defaultModel})`;
  }

  return "Provider default";
}

/**
 * Returns a short summary of the output format configured on an Agent step.
 */
function agentOutputSummary(step: Step): string {
  const fieldCount = agentSchemaKeys(step.settings.schema).length;

  if (fieldCount > 0) {
    return `JSON (${fieldCount} ${fieldCount === 1 ? "field" : "fields"})`;
  }

  return step.settings.outputFormat === "json" ? "JSON (free-form)" : "Text";
}

/**
 * Returns a short summary of authentication configured on an HTTP request step.
 */
function httpAuthSummary(step: Step): string {
  const auth = step.settings.auth;

  if (!auth || typeof auth !== "object" || Array.isArray(auth)) {
    return "None";
  }

  const record = auth as Record<string, unknown>;

  if (record.type === "bearer") {
    return "Bearer token";
  }

  if (record.type === "apiKey") {
    return `API key (${typeof record.header === "string" && record.header ? record.header : "X-API-Key"})`;
  }

  if (record.type === "basic") {
    return "Basic auth";
  }

  return "None";
}

/**
 * Returns a short summary of custom headers configured on an HTTP request step.
 */
function httpHeadersSummary(step: Step): string {
  const headers = step.settings.headers;
  let count = 0;

  if (Array.isArray(headers)) {
    count = headers.length;
  } else if (headers && typeof headers === "object") {
    count = Object.keys(headers).length;
  }

  return count > 0 ? `${count} ${count === 1 ? "header" : "headers"}` : "None";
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
 * Applies configured settings from HttpRequestModal to the selected step.
 */
function applyHttpRequestStep(settings: Record<string, unknown>): void {
  assignStepSettings(settings);
  httpModalOpen.value = false;
}

/**
 * Returns a short summary of the volume selected on an AI image step.
 */
function aiImageVolumeSummary(step: Step): string {
  const raw = stringSetting(step, "volume").trim();

  if (raw === "") {
    return "";
  }

  const match = props.volumes.find((volume) => volume.handle === raw || String(volume.id) === raw);

  return match?.name || match?.handle || raw;
}

/**
 * Returns a short summary of the filename and format configured on an AI image step.
 */
function aiImageFilenameSummary(step: Step): string {
  const name = stringSetting(step, "filename").trim() || "ai-image";
  const format = stringSetting(step, "filenameFormat").trim().toLowerCase();

  return format !== "" && format !== "auto" ? `${name}.${format}` : `${name} (auto)`;
}

/**
 * Applies configured settings from AiImageStepModal to the selected step.
 */
function applyAiImageStep(settings: Record<string, unknown>): void {
  assignStepSettings(settings);
  aiImageModalOpen.value = false;
}

/**
 * Applies configured settings from AgentStepModal to the selected step.
 */
function applyAgentStep(settings: Record<string, unknown>): void {
  assignStepSettings(settings);
  agentModalOpen.value = false;
}

/**
 * Applies configured settings from FindEntriesModal to the selected step.
 */
function applyFindEntriesStep(settings: Record<string, unknown>): void {
  assignStepSettings(settings);
  findModalOpen.value = false;
}

/**
 * Applies the configured settings from EntryStepModal to the selected step.
 */
function applyEntryStep(settings: Record<string, unknown>): void {
  assignStepSettings(settings);
  entryModalOpen.value = false;
}

/**
 * Opens the full-size editor modal for a step field.
 */
function openFieldEditor(target: EditorTarget): void {
  if (!selectedStep.value) {
    return;
  }

  editorField.value = target;
  editorDraft.value = stringSetting(selectedStep.value, target.key);
}

/**
 * Appends a variable token to the editor modal's draft value.
 */
function insertEditorToken(path: string): void {
  if (!editorField.value) {
    return;
  }

  editorDraft.value = `${editorDraft.value}${formatToken(path, editorField.value.editor === "expression")}`;
}

/**
 * Saves the editor modal's draft value back to the selected step.
 */
function applyFieldEditor(): void {
  if (!selectedStep.value || !editorField.value) {
    return;
  }

  if (editorField.value.key === "runIf") {
    setRunIf(editorDraft.value);
  } else {
    selectedStep.value.settings[editorField.value.key] = editorDraft.value;
  }

  editorField.value = null;
}

/**
 * Extracts root node handles referenced via `<handle>.` inside Twig tags or expressions.
 */
function extractStepRefs(value: unknown, isExpression = false): string[] {
  if (typeof value === "string") {
    const hasTwigTags = /\{[{%]/.test(value);

    const sources =
      isExpression && !hasTwigTags
        ? [value]
        : [...value.matchAll(/\{[{%][^]*?[}%]\}/g)].map((tag) => tag[0]);

    const locals = new Set<string>();

    for (const source of sources) {
      for (const match of source.matchAll(/\{%-?\s*set\s+([A-Za-z_]\w*)\b/g)) {
        locals.add(match[1]);
      }

      for (const match of source.matchAll(
        /\{%-?\s*for\s+([A-Za-z_]\w*)(?:\s*,\s*([A-Za-z_]\w*))?\s+in\b/g,
      )) {
        locals.add(match[1]);

        if (match[2]) {
          locals.add(match[2]);
        }
      }
    }

    return sources.flatMap((source) => {
      const stripped = source.replace(/'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"/g, " ");

      return [...stripped.matchAll(/(?<![\w.|])([A-Za-z_]\w*)\./g)].flatMap((match) =>
        locals.has(match[1]) ? [] : [match[1]],
      );
    });
  }

  if (Array.isArray(value)) {
    return value.flatMap((item) => extractStepRefs(item));
  }

  if (value && typeof value === "object") {
    return Object.values(value).flatMap((item) => extractStepRefs(item));
  }

  return [];
}

/**
 * Returns the handles a step reads from that are not an active trigger or earlier step.
 */
function brokenRefs(step: Step, index: number): string[] {
  const valid = new Set<string>([
    ...pipeline.triggers.map((trigger) => trigger.handle),
    ...pipeline.steps.slice(0, index).map((other) => other.handle),
  ]);

  if (isStepInLoop(index)) {
    valid.add("loop");
  }

  const refs = Object.entries(step.settings).flatMap(([key, value]) => {
    if (key === "schema" || key === "responseSchema") {
      return [];
    }

    const isExpression =
      key === "criteriaTwig" ||
      key === "runIf" ||
      fieldsFor(step).find((field) => field.key === key)?.editor === "expression";

    return extractStepRefs(value, isExpression);
  });

  return [...new Set(refs.filter((handle) => !valid.has(handle)))];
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
 * Returns whether a step type is a loop boundary node.
 */
function isLoopStep(type: string): boolean {
  return type === "loopStart" || type === "loopEnd";
}

/**
 * Returns whether every loopStart and loopEnd in the list is properly paired and not nested.
 */
function hasValidLoops(steps: Step[]): boolean {
  let inLoop = false;

  for (const step of steps) {
    if (step.type === "loopStart") {
      if (inLoop) {
        return false;
      }

      inLoop = true;
    } else if (step.type === "loopEnd") {
      if (!inLoop) {
        return false;
      }

      inLoop = false;
    }
  }

  return !inLoop;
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
 * Finds the index of the matching loopEnd for a loopStart, or loopStart for a loopEnd.
 */
function matchingLoopPartnerIndex(index: number): number {
  const step = pipeline.steps[index];

  if (!step) {
    return -1;
  }

  if (step.type === "loopStart") {
    for (let cursor = index + 1; cursor < pipeline.steps.length; cursor++) {
      if (pipeline.steps[cursor].type === "loopEnd") {
        return cursor;
      }
    }
  } else if (step.type === "loopEnd") {
    for (let cursor = index - 1; cursor >= 0; cursor--) {
      if (pipeline.steps[cursor].type === "loopStart") {
        return cursor;
      }
    }
  }

  return -1;
}

/**
 * Returns whether moving a step by one position preserves valid loop pairing.
 */
function canMoveStep(index: number, direction: -1 | 1): boolean {
  const target = index + direction;

  if (target < 0 || target >= pipeline.steps.length) {
    return false;
  }

  const next = [...pipeline.steps];
  const [step] = next.splice(index, 1);

  next.splice(target, 0, step);

  return hasValidLoops(next);
}

/**
 * Returns whether dropping a dragged step at a slot moves it and preserves valid loop pairing.
 */
function canDropAt(from: number, slot: number): boolean {
  if (slot === from || slot === from + 1) {
    return false;
  }

  const next = [...pipeline.steps];
  const [step] = next.splice(from, 1);

  next.splice(from < slot ? slot - 1 : slot, 0, step);

  return hasValidLoops(next);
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
    const partner = matchingLoopPartnerIndex(index);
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
  if (!canMoveStep(index, direction)) {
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

  dropSlot.value = canDropAt(from, slot) ? slot : null;
}

/**
 * Moves the dragged step to a connector slot.
 */
function dropAt(slot: number): void {
  if (dragging.value !== null && canDropAt(dragging.value, slot)) {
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
 * Parses comma-separated changed-field handles for an Entry saved trigger.
 */
function setTriggerChangedFields(trigger: Trigger, raw: string): void {
  trigger.settings.changedFields = raw
    .split(",")
    .map((item) => item.trim())
    .filter((item) => item !== "");
}

/**
 * Serializes a trigger's settings to only the fields relevant to its type.
 */
function serializeTriggerSettings(trigger: Trigger): Record<string, unknown> {
  if (trigger.type === "assetSaved") {
    return trigger.settings.volumes.length > 0
      ? selectedNames(trigger.settings.volumes, props.volumes)
      : "All volumes";
  }

  if (isEntryTrigger(trigger.type)) {
    const payload: Record<string, unknown> = {
      sections: [...trigger.settings.sections],
      entryTypes: [...trigger.settings.entryTypes],
      sites: [...trigger.settings.sites],
    };

    if (trigger.type === "entrySaved" && trigger.settings.changedFields.length > 0) {
      payload.changedFields = [...trigger.settings.changedFields];
    }

    return payload;
  }

  if (trigger.type === "assetSaved") {
    return {
      volumes: [...trigger.settings.volumes],
    };
  }

  if (trigger.type === "schedule") {
    return {
      frequency: trigger.settings.frequency,
      runAt: trigger.settings.runAt,
      time: trigger.settings.time,
      dayOfWeek: trigger.settings.dayOfWeek,
      dayOfMonth: trigger.settings.dayOfMonth,
      cron: trigger.settings.cron,
    };
  }

  return {};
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
      settings: serializeTriggerSettings(trigger),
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
 * Reads CSRF headers from the meta tag and Laravel's XSRF-TOKEN cookie.
 */
function csrfHeaders(): Record<string, string> {
  const headers: Record<string, string> = {};
  const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;

  if (meta) {
    headers["X-CSRF-TOKEN"] = meta;
  }

  const cookie = document.cookie
    .split("; ")
    .find((entry) => entry.startsWith("XSRF-TOKEN="))
    ?.slice("XSRF-TOKEN=".length);

  if (cookie) {
    try {
      headers["X-XSRF-TOKEN"] = decodeURIComponent(cookie);
    } catch {
      headers["X-XSRF-TOKEN"] = cookie;
    }
  }

  return headers;
}

/**
 * Runs the saved pipeline in dry-run mode and stores the result.
 */
async function runDryRun(): Promise<void> {
  if (!props.dryRunUrl || dryRunning.value) {
    return;
  }

  dryRunning.value = true;
  dryRunError.value = null;
  dryRunResult.value = null;

  const trimmed = String(dryRunEntryId.value).trim();
  const parsed = trimmed !== "" ? Number(trimmed) : null;
  const entryId = parsed !== null && Number.isInteger(parsed) && parsed > 0 ? parsed : null;
  const body: Record<string, unknown> = { entryId };
  const siteParsed = Number(String(dryRunSiteId.value).trim());

  if (Number.isInteger(siteParsed) && siteParsed > 0) {
    body.siteId = siteParsed;
  }

  if (
    dryRunTriggerHandle.value !== "" &&
    pipeline.triggers.some((trigger) => trigger.handle === dryRunTriggerHandle.value)
  ) {
    body.triggerHandle = dryRunTriggerHandle.value;
  }

  if (dryRunSkipAi.value) {
    body.skipAi = true;
  }

  try {
    const response = await fetch(props.dryRunUrl, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        ...csrfHeaders(),
      },
      body: JSON.stringify(body),
    });

    const payload = (await response.json().catch(() => null)) as
      | (DryRunResult & { error?: string; message?: string })
      | null;

    if (!response.ok || !payload) {
      dryRunError.value =
        payload?.error ?? payload?.message ?? `Dry run failed (${response.status}).`;

      return;
    }

    dryRunResult.value = payload;
  } catch {
    dryRunError.value = "Could not reach the server to run a dry run.";
  } finally {
    dryRunning.value = false;
  }
}

/**
 * Toggles the dry-run or live manual run bar so only one is open at a time.
 */
function toggleRunPanel(mode: "dry" | "live"): void {
  openRunPanel.value = openRunPanel.value === mode ? null : mode;
}

/**
 * Queues a live run for the pipeline's manual trigger.
 */
async function runNow(): Promise<void> {
  if (!props.runUrl || runningNow.value) {
    return;
  }

  runningNow.value = true;
  runNowError.value = null;
  runNowQueuedId.value = null;

  const parsed = Number(String(runNowEntryId.value).trim());
  const entryId = Number.isInteger(parsed) && parsed > 0 ? parsed : null;
  const body: Record<string, unknown> = { entryId };
  const siteParsed = Number(String(runNowSiteId.value).trim());

  if (Number.isInteger(siteParsed) && siteParsed > 0) {
    body.siteId = siteParsed;
  }

  if (
    runNowTriggerHandle.value !== "" &&
    manualTriggers.value.some((trigger) => trigger.handle === runNowTriggerHandle.value)
  ) {
    body.triggerHandle = runNowTriggerHandle.value;
  }

  try {
    const response = await fetch(props.runUrl, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        ...csrfHeaders(),
      },
      body: JSON.stringify(body),
    });

    const payload = (await response.json().catch(() => null)) as {
      id?: number;
      error?: string;
    } | null;

    if (!response.ok) {
      runNowError.value = payload?.error ?? `Run failed (${response.status}).`;

      return;
    }

    runNowQueuedId.value = payload?.id ?? null;
  } catch {
    runNowError.value = "Could not reach the server to queue the run.";
  } finally {
    runningNow.value = false;
  }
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
    <section v-if="openRunPanel === 'live' && runUrl && hasManualTrigger" class="dry-run run-now">
      <div class="dry-run-bar">
        <label v-if="manualTriggers.length > 1" class="dry-run-entry">
          Trigger
          <select v-model="runNowTriggerHandle" class="native-input run-now-trigger">
            <option value="">Default ({{ manualTriggers[0].handle }})</option>
            <option v-for="trigger in manualTriggers" :key="trigger.id" :value="trigger.handle">
              {{ trigger.handle }}
            </option>
          </select>
        </label>
        <label v-if="sites.length > 1" class="dry-run-entry">
          Site
          <select v-model="runNowSiteId" class="native-input run-now-site">
            <option value="">Default site</option>
            <option v-for="site in sites" :key="site.id" :value="String(site.id)">
              {{ site.name }}
            </option>
          </select>
        </label>
        <label class="dry-run-entry">
          Entry ID (optional)
          <input
            v-model="runNowEntryId"
            type="number"
            min="1"
            class="native-input"
            placeholder="e.g. 42"
          />
        </label>
        <craft-button
          type="button"
          variant="primary"
          class="run-now-submit"
          :disabled="runningNow"
          @click="runNow"
        >
          {{ runningNow ? "Queueing..." : "Run now" }}
        </craft-button>
      </div>
      <p v-if="runNowError" class="problem">{{ runNowError }}</p>
      <p v-else-if="runNowQueuedId !== null" class="run-now-queued">
        Queued run #{{ runNowQueuedId }}.
      </p>
    </section>
    <section v-if="openRunPanel === 'dry' && dryRunUrl" class="dry-run">
      <div class="dry-run-bar">
        <label v-if="pipeline.triggers.length > 1" class="dry-run-entry">
          Trigger
          <select v-model="dryRunTriggerHandle" class="native-input dry-run-trigger">
            <option value="">Default ({{ pipeline.triggers[0].handle }})</option>
            <option v-for="trigger in pipeline.triggers" :key="trigger.id" :value="trigger.handle">
              {{ describeTrigger(trigger.type).label }} ({{ trigger.handle }})
            </option>
          </select>
        </label>
        <label v-if="sites.length > 1" class="dry-run-entry">
          Site
          <select v-model="dryRunSiteId" class="native-input dry-run-site">
            <option value="">Default site</option>
            <option v-for="site in sites" :key="site.id" :value="String(site.id)">
              {{ site.name }}
            </option>
          </select>
        </label>
        <label class="dry-run-entry">
          Entry ID (optional)
          <input
            v-model="dryRunEntryId"
            type="number"
            min="1"
            class="native-input"
            placeholder="e.g. 42"
          />
        </label>
        <label v-if="hasAgentStep" class="choice dry-run-skip-ai">
          <input v-model="dryRunSkipAi" type="checkbox" class="dry-run-skip-ai-input" />
          Skip live AI calls
        </label>
        <craft-button
          type="button"
          variant="primary"
          class="run-dry-run"
          :disabled="dryRunning"
          @click="runDryRun"
        >
          {{ dryRunning ? "Running..." : "Run dry run" }}
        </craft-button>
      </div>
      <p v-if="dryRunError" class="problem">{{ dryRunError }}</p>
      <div v-if="dryRunResult" class="dry-run-result">
        <div class="dry-run-summary">
          <craft-badge>{{ dryRunResult.status }}</craft-badge>
          <span v-if="dryRunResult.error" class="problem">{{ dryRunResult.error }}</span>
        </div>
        <ol v-if="dryRunResult.steps.length > 0" class="dry-run-steps">
          <li
            v-for="(step, stepIndex) in dryRunResult.steps"
            :key="`${step.handle}-${stepIndex}`"
            class="dry-run-step"
          >
            <div class="dry-run-step-head">
              <span class="kind">{{ step.handle }}</span>
              <craft-badge v-if="step.status">{{ step.status }}</craft-badge>
              <span v-if="step.durationMs !== null" class="about">{{ step.durationMs }} ms</span>
              <span v-if="step.tokens !== null" class="about">{{ step.tokens }} tokens</span>
            </div>
            <p v-if="step.error" class="problem">{{ step.error }}</p>
            <pre v-if="step.output" class="dry-run-output">{{
              JSON.stringify(step.output, null, 2)
            }}</pre>
          </li>
        </ol>
      </div>
    </section>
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
              <craft-icon :name="describeTrigger(trigger.type).icon" />
            </span>
            <span class="text">
              <span class="label">{{ describeTrigger(trigger.type).label }}</span>
              <span class="about">{{ triggerSummary(trigger) }}</span>
              <span class="kind">{{ trigger.handle }}</span>
            </span>
            <span
              class="status"
              role="img"
              :aria-label="nodeServerError('triggers', triggerIndex) ?? triggerStatusLabel(trigger)"
              :class="`is-${nodeServerError('triggers', triggerIndex) ? 'error' : triggerStatus(trigger)}`"
              :title="nodeServerError('triggers', triggerIndex) ?? triggerStatusLabel(trigger)"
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
            <template v-if="selectedTrigger">
              <p v-if="selectedTriggerServerError" class="problem">
                {{ selectedTriggerServerError }}
              </p>
              <craft-field label="Runs when">
                <select
                  slot="input"
                  v-model="selectedTrigger.type"
                  class="native"
                  @change="onTriggerTypeChange(selectedTrigger)"
                >
                  <option v-for="trigger in triggers" :key="trigger.value" :value="trigger.value">
                    {{ trigger.label }}
                  </option>
                </select>
              </craft-field>
              <template v-if="isEntryTrigger(selectedTrigger.type)">
                <craft-field label="Sections" required>
                  <div
                    slot="input"
                    class="filter-summary"
                    :class="{ 'is-missing': selectedTrigger.settings.sections.length === 0 }"
                  >
                    <div v-if="selectedTrigger.settings.sections.length > 0" class="chips">
                      <craft-badge
                        v-for="section in selectedOptions(
                          selectedTrigger.settings.sections,
                          props.sections,
                        )"
                        :key="section.id"
                      >
                        {{ section.name }}
                      </craft-badge>
                    </div>
                    <p v-else class="hint">No sections selected.</p>
                    <craft-button
                      type="button"
                      class="choose-sections"
                      @click="openFilterModal('sections')"
                    >
                      Select sections
                    </craft-button>
                  </div>
                </craft-field>
                <craft-field
                  label="Entry types"
                  help-text="Leave on All to match every entry type in the selected sections."
                >
                  <div slot="input" class="filter-summary">
                    <template v-if="selectedTrigger.settings.sections.length > 0">
                      <div v-if="selectedTrigger.settings.entryTypes.length > 0" class="chips">
                        <craft-badge
                          v-for="entryType in selectedOptions(
                            selectedTrigger.settings.entryTypes,
                            props.entryTypes,
                          )"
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
                  v-if="props.sites.length > 0"
                  label="Sites"
                  help-text="Leave on All to match every site."
                >
                  <div slot="input" class="checklist">
                    <label class="choice">
                      <input
                        type="checkbox"
                        :checked="selectedTrigger.settings.sites.length === 0"
                        @change="clearSites(selectedTrigger, $event)"
                      />
                      All sites
                    </label>
                    <label v-for="site in props.sites" :key="site.id" class="choice">
                      <input
                        type="checkbox"
                        :checked="selectedTrigger.settings.sites.includes(site.id)"
                        @change="toggleId(selectedTrigger.settings.sites, site.id)"
                      />
                      {{ site.name }}
                    </label>
                  </div>
                </craft-field>
                <craft-field
                  v-if="selectedTrigger.type === 'entrySaved'"
                  label="Changed fields (optional)"
                  help-text="Comma-separated attribute or field handles (e.g. title, summary). Only runs when at least one changed."
                >
                  <craft-input
                    slot="input"
                    class="changed-fields-input"
                    :value.prop="selectedTrigger.settings.changedFields.join(', ')"
                    placeholder="e.g. title, summary"
                    @input="
                      setTriggerChangedFields(
                        selectedTrigger,
                        ($event.target as HTMLInputElement).value,
                      )
                    "
                  />
                </craft-field>
              </template>
              <template v-else-if="selectedTrigger.type === 'assetSaved'">
                <craft-field
                  v-if="props.volumes.length > 0"
                  label="Volumes"
                  help-text="Leave on All to match assets saved in any volume."
                >
                  <div slot="input" class="checklist">
                    <label class="choice">
                      <input
                        type="checkbox"
                        :checked="selectedTrigger.settings.volumes.length === 0"
                        @change="clearVolumes(selectedTrigger, $event)"
                      />
                      All volumes
                    </label>
                    <label v-for="volume in props.volumes" :key="volume.id" class="choice">
                      <input
                        type="checkbox"
                        :checked="selectedTrigger.settings.volumes.includes(volume.id)"
                        @change="toggleId(selectedTrigger.settings.volumes, volume.id)"
                      />
                      {{ volume.name }}
                    </label>
                  </div>
                </craft-field>
              </template>
              <template v-else-if="selectedTrigger.type === 'schedule'">
                <craft-field label="Schedule">
                  <select slot="input" v-model="selectedTrigger.settings.frequency" class="native">
                    <option
                      v-for="option in scheduleFrequencies"
                      :key="option.value"
                      :value="option.value"
                    >
                      {{ option.label }}
                    </option>
                  </select>
                </craft-field>
                <craft-field
                  v-if="selectedTrigger.settings.frequency === 'once'"
                  label="Date and time"
                  required
                >
                  <input
                    slot="input"
                    v-model="selectedTrigger.settings.runAt"
                    class="native-input"
                    :class="{ 'is-missing': selectedTrigger.settings.runAt.trim() === '' }"
                    type="datetime-local"
                  />
                </craft-field>
                <craft-field
                  v-else-if="selectedTrigger.settings.frequency === 'weekly'"
                  label="Day of week"
                >
                  <select
                    slot="input"
                    v-model.number="selectedTrigger.settings.dayOfWeek"
                    class="native"
                  >
                    <option v-for="(day, index) in weekdays" :key="day" :value="index">
                      {{ day }}
                    </option>
                  </select>
                </craft-field>
                <craft-field
                  v-else-if="selectedTrigger.settings.frequency === 'monthly'"
                  label="Day of month"
                >
                  <input
                    slot="input"
                    v-model.number="selectedTrigger.settings.dayOfMonth"
                    class="native-input"
                    :class="{
                      'is-missing': !isValidDayOfMonth(selectedTrigger.settings.dayOfMonth),
                    }"
                    type="number"
                    min="1"
                    max="31"
                    step="1"
                  />
                </craft-field>
                <craft-field
                  v-if="
                    selectedTrigger.settings.frequency === 'daily' ||
                    selectedTrigger.settings.frequency === 'weekly' ||
                    selectedTrigger.settings.frequency === 'monthly'
                  "
                  label="Time"
                  required
                >
                  <input
                    slot="input"
                    v-model="selectedTrigger.settings.time"
                    class="native-input"
                    :class="{ 'is-missing': selectedTrigger.settings.time.trim() === '' }"
                    type="time"
                  />
                </craft-field>
                <craft-field
                  v-else-if="selectedTrigger.settings.frequency === 'cron'"
                  label="Cron expression"
                  help-text="Five fields: minute hour day month weekday."
                  required
                >
                  <craft-input
                    slot="input"
                    v-model="selectedTrigger.settings.cron"
                    :class="{ 'is-missing': selectedTrigger.settings.cron.trim() === '' }"
                    placeholder="0 9 * * *"
                  />
                </craft-field>
              </template>
              <p v-else class="hint">Runs when started manually from the control panel.</p>
              <craft-field label="Handle" help-text="Steps read this trigger's data by its handle.">
                <craft-input slot="input" v-model="selectedTrigger.handle" />
              </craft-field>
              <p v-if="selectedTriggerHandleError" class="problem">
                {{ selectedTriggerHandleError }}
              </p>
              <craft-button
                type="button"
                variant="danger"
                :disabled="pipeline.triggers.length <= 1"
                @click="removeTrigger(selectedTrigger.id)"
              >
                Remove trigger
              </craft-button>
            </template>
            <template v-else-if="selectedStep">
              <p v-if="selectedStepServerError" class="problem">
                {{ selectedStepServerError }}
              </p>
              <p v-for="handle in selectedBroken" :key="handle" class="problem">
                Reads {{ handle }}, which is not a trigger or earlier step.
              </p>
              <p v-if="selectedStep.type === 'loopEnd'" class="hint">
                Marks the end of the loop started by
                <code>{{
                  pipeline.steps[matchingLoopPartnerIndex(selectedIndex)]?.handle ?? "loop_start"
                }}</code
                >. Steps between them run once per item.
              </p>
              <template v-if="selectedStep.type === 'findEntries'">
                <dl class="entry-summary">
                  <div
                    class="entry-summary-row"
                    :class="{ 'is-missing': isFindEntriesLimitMissing(selectedStep) }"
                  >
                    <dt>Limit</dt>
                    <dd>
                      <template v-if="stringSetting(selectedStep, 'limit') !== ''">
                        {{ stringSetting(selectedStep, "limit") }}
                      </template>
                      <span v-else class="hint">Not set</span>
                    </dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Sections</dt>
                    <dd>
                      {{
                        findScopeSummary(
                          props.sections,
                          selectedStep.settings.sections,
                          selectedStep.settings.section,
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
                          props.entryTypes,
                          selectedStep.settings.entryTypes,
                          selectedStep.settings.entryType,
                          "All entry types",
                        )
                      }}
                    </dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Status</dt>
                    <dd>{{ stringSetting(selectedStep, "status") || "Live" }}</dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Filters</dt>
                    <dd>{{ findFiltersSummary(selectedStep) }}</dd>
                  </div>
                </dl>
                <craft-button
                  type="button"
                  variant="primary"
                  class="configure-find-entries"
                  @click="findModalOpen = true"
                >
                  Configure
                </craft-button>
              </template>
              <template v-if="isEntryWriteStep(selectedStep)">
                <dl class="entry-summary">
                  <div
                    v-if="selectedStep.type === 'updateEntry'"
                    class="entry-summary-row"
                    :class="{ 'is-missing': !hasSettingValue(selectedStep, 'entry') }"
                  >
                    <dt>Entry ID</dt>
                    <dd>
                      <template v-if="stringSetting(selectedStep, 'entry').trim() !== ''">
                        {{ stringSetting(selectedStep, "entry") }}
                      </template>
                      <span v-else class="hint">Not set</span>
                    </dd>
                  </div>
                  <div
                    class="entry-summary-row"
                    :class="{
                      'is-missing':
                        selectedStep.type === 'createEntry' &&
                        (!createEntrySection(selectedStep) || !createEntryType(selectedStep)),
                    }"
                  >
                    <dt>Destination</dt>
                    <dd>
                      <template
                        v-if="createEntrySection(selectedStep) && createEntryType(selectedStep)"
                      >
                        {{ createEntrySection(selectedStep)?.name }} →
                        {{ createEntryType(selectedStep)?.name }}
                      </template>
                      <span v-else class="hint">Not configured</span>
                    </dd>
                  </div>
                  <div v-if="selectedStep.type === 'createEntry'" class="entry-summary-row">
                    <dt>Author</dt>
                    <dd>
                      {{ createEntryAuthor(selectedStep)?.name ?? "None" }}
                    </dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Save</dt>
                    <dd>{{ entrySaveSummary(selectedStep) }}</dd>
                  </div>
                  <div
                    v-if="
                      stringSetting(selectedStep, 'title') ||
                      isCreateEntryTitleMissing(selectedStep)
                    "
                    class="entry-summary-row"
                    :class="{ 'is-missing': isCreateEntryTitleMissing(selectedStep) }"
                  >
                    <dt>Title</dt>
                    <dd>
                      <template v-if="stringSetting(selectedStep, 'title')">
                        {{ stringSetting(selectedStep, "title") }}
                      </template>
                      <span v-else class="hint">Not set</span>
                    </dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Fields</dt>
                    <dd>
                      <div v-if="mappedFieldHandles(selectedStep).length > 0" class="chips">
                        <craft-badge
                          v-for="handle in mappedFieldHandles(selectedStep)"
                          :key="handle"
                        >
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
                  @click="entryModalOpen = true"
                >
                  Configure
                </craft-button>
              </template>
              <template v-if="selectedStep.type === 'agent'">
                <dl class="entry-summary">
                  <div class="entry-summary-row">
                    <dt>Provider</dt>
                    <dd>{{ aiProviderSummary(selectedStep, props.ai) }}</dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Model</dt>
                    <dd>{{ agentModelSummary(selectedStep) }}</dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Output</dt>
                    <dd>{{ agentOutputSummary(selectedStep) }}</dd>
                  </div>
                  <div
                    class="entry-summary-row"
                    :class="{ 'is-missing': !hasSettingValue(selectedStep, 'prompt') }"
                  >
                    <dt>Prompt</dt>
                    <dd>
                      <template v-if="stringSetting(selectedStep, 'prompt').trim() !== ''">
                        {{ stringSetting(selectedStep, "prompt") }}
                      </template>
                      <span v-else class="hint">Not set</span>
                    </dd>
                  </div>
                </dl>
                <craft-button
                  type="button"
                  variant="primary"
                  class="configure-agent-step"
                  @click="agentModalOpen = true"
                >
                  Configure
                </craft-button>
              </template>
              <template v-if="selectedStep.type === 'aiImage'">
                <dl class="entry-summary">
                  <div class="entry-summary-row">
                    <dt>Provider</dt>
                    <dd>{{ aiProviderSummary(selectedStep, props.aiImage) }}</dd>
                  </div>
                  <div
                    class="entry-summary-row"
                    :class="{ 'is-missing': !hasSettingValue(selectedStep, 'volume') }"
                  >
                    <dt>Volume</dt>
                    <dd>
                      <template v-if="aiImageVolumeSummary(selectedStep) !== ''">
                        {{ aiImageVolumeSummary(selectedStep) }}
                      </template>
                      <span v-else class="hint">Not set</span>
                    </dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Folder</dt>
                    <dd>
                      <template v-if="stringSetting(selectedStep, 'folder').trim() !== ''">
                        {{ stringSetting(selectedStep, "folder") }}
                      </template>
                      <span v-else class="hint">Volume root</span>
                    </dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Filename</dt>
                    <dd>{{ aiImageFilenameSummary(selectedStep) }}</dd>
                  </div>
                  <div
                    class="entry-summary-row"
                    :class="{ 'is-missing': !hasSettingValue(selectedStep, 'prompt') }"
                  >
                    <dt>Prompt</dt>
                    <dd>
                      <template v-if="stringSetting(selectedStep, 'prompt').trim() !== ''">
                        {{ stringSetting(selectedStep, "prompt") }}
                      </template>
                      <span v-else class="hint">Not set</span>
                    </dd>
                  </div>
                </dl>
                <craft-button
                  type="button"
                  variant="primary"
                  class="configure-ai-image-step"
                  @click="aiImageModalOpen = true"
                >
                  Configure
                </craft-button>
              </template>
              <template v-if="selectedStep.type === 'httpRequest'">
                <dl class="entry-summary">
                  <div class="entry-summary-row">
                    <dt>Method</dt>
                    <dd>{{ stringSetting(selectedStep, "method").toUpperCase() || "GET" }}</dd>
                  </div>
                  <div
                    class="entry-summary-row"
                    :class="{ 'is-missing': !hasSettingValue(selectedStep, 'url') }"
                  >
                    <dt>URL</dt>
                    <dd>
                      <template v-if="stringSetting(selectedStep, 'url').trim() !== ''">
                        {{ stringSetting(selectedStep, "url") }}
                      </template>
                      <span v-else class="hint">Not set</span>
                    </dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Auth</dt>
                    <dd>{{ httpAuthSummary(selectedStep) }}</dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Headers</dt>
                    <dd>{{ httpHeadersSummary(selectedStep) }}</dd>
                  </div>
                  <div class="entry-summary-row">
                    <dt>Response</dt>
                    <dd>
                      <template
                        v-if="agentSchemaKeys(selectedStep.settings.responseSchema).length > 0"
                      >
                        Schema ({{ agentSchemaKeys(selectedStep.settings.responseSchema).length }}
                        {{
                          agentSchemaKeys(selectedStep.settings.responseSchema).length === 1
                            ? "field"
                            : "fields"
                        }})
                      </template>
                      <template v-else>Default</template>
                    </dd>
                  </div>
                </dl>
                <craft-button
                  type="button"
                  variant="primary"
                  class="configure-http-step"
                  @click="httpModalOpen = true"
                >
                  Configure
                </craft-button>
              </template>
              <div
                v-for="field in fieldsFor(selectedStep)"
                :key="field.key"
                class="setting"
                :class="{ 'is-missing': isFieldMissing(selectedStep, field) }"
              >
                <craft-field
                  :label="field.label"
                  :required="!field.optional"
                  :help-text="fieldHelpText(field)"
                >
                  <select
                    v-if="field.options"
                    slot="input"
                    class="native"
                    :value="stringSetting(selectedStep, field.key) || field.options[0]?.value || ''"
                    @change="
                      selectedStep.settings[field.key] = ($event.target as HTMLSelectElement).value
                    "
                  >
                    <option
                      v-for="option in field.options"
                      :key="option.value"
                      :value="option.value"
                    >
                      {{ option.label }}
                    </option>
                  </select>
                  <craft-textarea
                    v-else-if="field.editor"
                    slot="input"
                    monospace
                    :rows="3"
                    :value.prop="stringSetting(selectedStep, field.key)"
                    @input="
                      selectedStep.settings[field.key] = (
                        $event.target as HTMLTextAreaElement
                      ).value
                    "
                  />
                  <craft-input
                    v-else
                    slot="input"
                    :value.prop="stringSetting(selectedStep, field.key)"
                    @input="
                      selectedStep.settings[field.key] = ($event.target as HTMLInputElement).value
                    "
                  />
                </craft-field>
                <div v-if="field.editor" class="setting-actions">
                  <button
                    type="button"
                    class="open-editor"
                    @click="
                      openFieldEditor({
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
              <div
                v-if="selectedStep.type !== 'loopEnd' && selectedStep.type !== 'continueIf'"
                class="setting"
              >
                <craft-field
                  label="Run if (optional)"
                  help-text="Sandboxed Twig condition. Leave blank to always run; when false, this step is skipped and later steps continue."
                >
                  <craft-input
                    slot="input"
                    class="run-if-input"
                    :value.prop="stringSetting(selectedStep, 'runIf')"
                    placeholder="e.g. entry_saved.data.entry.status == 'live'"
                    @input="setRunIf(($event.target as HTMLInputElement).value)"
                  />
                </craft-field>
                <div class="setting-actions">
                  <button
                    type="button"
                    class="open-editor"
                    @click="
                      openFieldEditor({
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
              <craft-field
                label="Handle"
                help-text="Later steps read this step's output by its handle."
              >
                <craft-input slot="input" v-model="selectedStep.handle" />
              </craft-field>
              <p v-if="selectedHandleError" class="problem">{{ selectedHandleError }}</p>
              <div class="move">
                <craft-button
                  type="button"
                  :disabled="!canMoveStep(selectedIndex, -1)"
                  @click="moveStep(selectedIndex, -1)"
                >
                  <craft-icon name="arrow-up" /> Move up
                </craft-button>
                <craft-button
                  type="button"
                  :disabled="!canMoveStep(selectedIndex, 1)"
                  @click="moveStep(selectedIndex, 1)"
                >
                  <craft-icon name="arrow-down" /> Move down
                </craft-button>
              </div>
              <craft-button
                v-if="!isLoopStep(selectedStep.type)"
                type="button"
                @click="duplicateStep(selectedIndex)"
              >
                <craft-icon name="copy" /> Duplicate
              </craft-button>
              <craft-button type="button" variant="danger" @click="removeStep(selectedStep.id)">
                {{ isLoopStep(selectedStep.type) ? "Remove loop" : "Remove step" }}
              </craft-button>
            </template>
          </div>
        </template>
        <p v-else class="hint">Select a node to edit it, or press + to add a step.</p>
      </aside>
    </div>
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
    <FindEntriesModal
      v-if="selectedStep && selectedStep.type === 'findEntries'"
      :key="selectedStep.id"
      :open="findModalOpen"
      :settings="selectedStep.settings"
      :sections="props.sections"
      :entry-types="props.entryTypes"
      :sites="props.sites"
      :authors="props.authors"
      :data-groups="findModalOpen ? dataGroups : []"
      @close="findModalOpen = false"
      @apply="applyFindEntriesStep"
    />
    <EntryStepModal
      v-if="selectedStep && isEntryWriteStep(selectedStep)"
      :key="selectedStep.id"
      :open="entryModalOpen"
      :step-type="selectedStep.type as 'createEntry' | 'updateEntry'"
      :settings="selectedStep.settings"
      :sections="props.sections"
      :entry-types="props.entryTypes"
      :authors="props.authors"
      :data-groups="entryModalOpen ? dataGroups : []"
      @close="entryModalOpen = false"
      @apply="applyEntryStep"
    />
    <AgentStepModal
      v-if="selectedStep && selectedStep.type === 'agent'"
      :key="selectedStep.id"
      :open="agentModalOpen"
      :handle="selectedStep.handle"
      :settings="selectedStep.settings"
      :ai="props.ai"
      :data-groups="agentModalOpen ? dataGroups : []"
      @close="agentModalOpen = false"
      @apply="applyAgentStep"
    />
    <AiImageStepModal
      v-if="selectedStep && selectedStep.type === 'aiImage'"
      :key="selectedStep.id"
      :open="aiImageModalOpen"
      :handle="selectedStep.handle"
      :settings="selectedStep.settings"
      :ai="props.aiImage"
      :volumes="props.volumes"
      :data-groups="aiImageModalOpen ? dataGroups : []"
      @close="aiImageModalOpen = false"
      @apply="applyAiImageStep"
    />
    <HttpRequestModal
      v-if="selectedStep && selectedStep.type === 'httpRequest'"
      :key="selectedStep.id"
      :open="httpModalOpen"
      :handle="selectedStep.handle"
      :settings="selectedStep.settings"
      :env-vars="props.envVars"
      :test-http-url="props.testHttpUrl"
      :data-groups="httpModalOpen ? dataGroups : []"
      @close="httpModalOpen = false"
      @apply="applyHttpRequestStep"
    />
    <craft-dialog
      class="editor-modal"
      :open.prop="editorField !== null"
      :label="editorField?.label ?? ''"
      close-on-outside-click
      @craft-hide="editorField = null"
    >
      <div v-if="editorField" class="editor-modal-body">
        <p class="hint editor-syntax-hint">
          <template v-if="editorField.editor === 'expression'">
            Write a Twig expression (e.g. <code>entry_saved.data.entry.title != ''</code>) or a full
            Twig template using
            <code>&#123;% if ... %&#125;true&#123;% else %&#125;false&#123;% endif %&#125;</code>.
          </template>
          <template v-else>
            Write a Twig template using <code>&#123;&#123; ... &#125;&#125;</code> for values or
            <code>&#123;% ... %&#125;</code> for logic.
          </template>
        </p>
        <textarea
          v-model="editorDraft"
          class="native-input editor-input"
          rows="8"
          spellcheck="false"
        />
        <div class="editor-data">
          <p class="group">Available data</p>
          <p class="hint editor-data-hint">Click a variable to insert it.</p>
          <div v-for="group in dataGroups" :key="group.label" class="editor-data-group">
            <p class="editor-data-label">{{ group.label }}</p>
            <div class="tokens">
              <button
                v-for="path in group.paths"
                :key="path"
                type="button"
                class="token editor-token"
                @click="insertEditorToken(path)"
              >
                {{ formatToken(path, editorField.editor === "expression") }}
              </button>
            </div>
            <p v-if="group.hint" class="hint editor-data-hint">{{ group.hint }}</p>
          </div>
          <p v-if="!hasEarlierStepOutputs" class="hint editor-data-hint">
            Add steps above this one to use their outputs via
            <code>&lt;handle&gt;.data.&lt;key&gt;</code>.
          </p>
        </div>
      </div>
      <div slot="footer" class="modal-footer">
        <craft-button type="button" class="editor-cancel" @click="editorField = null">
          Cancel
        </craft-button>
        <craft-button
          type="button"
          variant="primary"
          class="editor-apply"
          @click="applyFieldEditor"
        >
          Done
        </craft-button>
      </div>
    </craft-dialog>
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

.tone-ai {
  color: var(--c-color-purple-on-quiet, var(--c-color-violet-on-quiet));
  background: var(--c-color-purple-fill-quiet, var(--c-color-violet-fill-quiet));
}

.tone-connect {
  color: var(--c-color-cyan-on-quiet);
  background: var(--c-color-cyan-fill-quiet);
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

.name.is-missing,
.setting.is-missing craft-input,
.setting.is-missing craft-textarea,
.native-input.is-missing,
craft-input.is-missing {
  border-radius: var(--c-radius-md);
  outline: 1.5px solid var(--c-color-warning-fill-loud);
}

.filter-summary.is-missing,
.entry-summary-row.is-missing {
  padding: 0.35rem 0.5rem;
  border-radius: 6px;
  border: 1px solid var(--c-color-warning-fill-loud);
}

.filter-summary.is-missing .hint,
.entry-summary-row.is-missing .hint {
  color: var(--c-color-warning-on-quiet);
}

.setting {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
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

.move {
  display: flex;
  gap: 0.5rem;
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

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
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

.editor-modal {
  --c-dialog-inline-size: min(92vw, 48rem);
  --c-dialog-max-inline-size: min(92vw, 48rem);
}

.editor-modal-body {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.editor-input {
  width: 100%;
  box-sizing: border-box;
  font-family: ui-monospace, monospace;
  font-size: 0.875rem;
  line-height: 1.5;
  resize: vertical;
}

.editor-syntax-hint,
.editor-data-hint {
  margin: 0;
  font-size: 0.8rem;
}

.editor-data {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  padding-block-start: 0.5rem;
  border-top: 1px solid var(--c-color-border-quiet);
}

.editor-data .group {
  margin: 0;
}

.editor-data-group {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.editor-data-label {
  margin: 0;
  font-size: 0.8rem;
  font-weight: 600;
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

.dry-run {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  margin-block-end: 1rem;
  padding: 1rem;
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: var(--c-radius-lg);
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

.dry-run-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 0.75rem;
}

.dry-run-entry {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  font-size: 0.85rem;
}

.dry-run-result {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.dry-run-summary {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.dry-run-steps {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.dry-run-step {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  padding: 0.6rem;
  background: var(--c-surface-sunken);
  border-radius: 6px;
}

.dry-run-step-head {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.dry-run-output {
  margin: 0;
  padding: 0.5rem;
  overflow-x: auto;
  font-size: 0.8rem;
  background: var(--c-surface-raised);
  border-radius: 4px;
}
</style>
