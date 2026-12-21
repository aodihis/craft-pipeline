<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from "vue";

interface Option {
  id: number;
  name: string;
  handle: string;
}

type TriggerType = "entryCreated" | "entrySaved" | "entryRemoved" | "schedule" | "manual";

type ScheduleFrequency = "once" | "hourly" | "daily" | "weekly" | "monthly" | "cron";

interface TriggerSettings {
  sections: number[];
  entryTypes: number[];
  sites: number[];
  frequency: ScheduleFrequency;
  runAt: string;
  time: string;
  dayOfWeek: number;
  dayOfMonth: number;
  cron: string;
}

interface Trigger {
  id: string;
  type: TriggerType;
  settings: TriggerSettings;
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
  settings: Record<string, string>;
}

interface Field {
  key: string;
  label: string;
  plain?: boolean;
  optional?: boolean;
}

interface StepType {
  type: string;
  icon: string;
  group: string;
  about: string;
}

const props = withDefaults(
  defineProps<{
    title: string;
    id: number | null;
    indexUrl: string;
    sections?: Option[];
    entryTypes?: Option[];
    sites?: Option[];
  }>(),
  {
    sections: () => [],
    entryTypes: () => [],
    sites: () => [],
  },
);

const triggers: TriggerDefinition[] = [
  { value: "entryCreated", label: "Entry created", icon: "bolt" },
  { value: "entrySaved", label: "Entry saved", icon: "bolt" },
  { value: "entryRemoved", label: "Entry removed", icon: "trash" },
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
    type: "Condition",
    icon: "code-branch",
    group: "Logic",
    about: "Stop unless a check passes",
  },
  {
    type: "Transform",
    icon: "wand-magic-sparkles",
    group: "Logic",
    about: "Build a value with Twig",
  },
  {
    type: "Find entries",
    icon: "magnifying-glass",
    group: "Entries",
    about: "Look up entries to use",
  },
  {
    type: "Create entry",
    icon: "plus",
    group: "Entries",
    about: "Write a new draft entry",
  },
  {
    type: "Update entry",
    icon: "database",
    group: "Entries",
    about: "Change an existing entry",
  },
  { type: "Agent", icon: "robot", group: "Connect", about: "Ask an AI model" },
  {
    type: "HTTP request",
    icon: "globe",
    group: "Connect",
    about: "Call another service",
  },
  { type: "Send email", icon: "envelope", group: "Connect", about: "Email someone" },
];

const groups = ["Logic", "Entries", "Connect"];

const outputsByType: Record<string, string[]> = {
  Agent: ["text"],
  "HTTP request": ["status", "body"],
};

const fieldsByType: Record<string, Field[]> = {
  Condition: [{ key: "expression", label: "Continue when" }],
  Transform: [{ key: "value", label: "Value" }],
  "Find entries": [
    { key: "section", label: "Section", plain: true },
    { key: "limit", label: "Limit", plain: true },
  ],
  "Create entry": [
    { key: "section", label: "Section", plain: true },
    { key: "title", label: "Title" },
  ],
  "Update entry": [
    { key: "entry", label: "Entry" },
    { key: "title", label: "Title", optional: true },
  ],
  Agent: [{ key: "prompt", label: "Prompt" }],
  "HTTP request": [
    { key: "url", label: "URL" },
    { key: "body", label: "Body", optional: true },
  ],
  "Send email": [
    { key: "to", label: "To" },
    { key: "subject", label: "Subject" },
    { key: "body", label: "Body", optional: true },
  ],
};

/**
 * Creates a trigger with a unique ID and default settings.
 */
function createTrigger(type: TriggerType = "manual"): Trigger {
  return {
    id: crypto.randomUUID(),
    type,
    settings: {
      sections: [],
      entryTypes: [],
      sites: [],
      frequency: "once",
      runAt: "",
      time: "09:00",
      dayOfWeek: 1,
      dayOfMonth: 1,
      cron: "",
    },
  };
}

const pipeline = reactive({
  name: "",
  enabled: true,
  triggers: [createTrigger("manual")] as Trigger[],
  steps: [] as Step[],
});

const selected = ref<string | null>(null);
const inserting = ref<string | null>(null);
const adding = ref<number | null>(null);
const dragging = ref<number | null>(null);
const dropSlot = ref<number | null>(null);
const announcement = ref("");
const page = ref<HTMLElement | null>(null);
const canvas = ref<HTMLElement | null>(null);
const search = ref("");
const searchInput = ref<HTMLInputElement[]>([]);

const selectedTrigger = computed(() =>
  pipeline.triggers.find((trigger) => trigger.id === selected.value),
);

const entryFilters = computed(() => [
  {
    key: "sections" as const,
    label: "Sections",
    allLabel: "All sections",
    help: "Leave on All to match every section.",
    options: props.sections,
  },
  {
    key: "entryTypes" as const,
    label: "Entry types",
    allLabel: "All entry types",
    help: "Leave on All to match every entry type.",
    options: props.entryTypes,
  },
  ...(props.sites.length > 0
    ? [
        {
          key: "sites" as const,
          label: "Sites",
          allLabel: "All sites",
          help: "Leave on All to match every site.",
          options: props.sites,
        },
      ]
    : []),
]);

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
      title: selectedStep.value.type,
      about: step.about,
      icon: step.icon,
      tone: step.group.toLowerCase(),
    };
  }

  return null;
});

const statuses = computed(() =>
  pipeline.steps.map((step, index) => {
    if (handleError(step) || brokenRefs(step, index).length > 0) {
      return "error";
    }

    return fieldsFor(step).some((field) => !field.optional && !step.settings[field.key]?.trim())
      ? "setup"
      : "ok";
  }),
);

const attention = computed(() => statuses.value.filter((status) => status !== "ok").length);

const selectedHandleError = computed(() =>
  selectedStep.value ? handleError(selectedStep.value) : null,
);

const selectedBroken = computed(() =>
  selectedStep.value ? brokenRefs(selectedStep.value, selectedIndex.value) : [],
);

const tokens = computed(() => [
  ...(pipeline.triggers.some((trigger) => isEntryTrigger(trigger.type))
    ? ["{{ entry.id }}", "{{ entry.title }}"]
    : []),
  "{{ trigger.type }}",
  ...pipeline.steps
    .slice(0, Math.max(selectedIndex.value, 0))
    .flatMap((step) =>
      (outputsByType[step.type] ?? []).map((key) => `{{ steps.${step.handle}.${key} }}`),
    ),
]);

watch(selected, () => {
  inserting.value = null;
});

const matches = computed(() => {
  const query = search.value.trim().toLowerCase();

  return stepTypes.filter((step) => step.type.toLowerCase().includes(query));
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
 * Returns a short human-readable summary of a trigger's settings.
 */
function triggerSummary(trigger: Trigger): string {
  if (trigger.type === "manual") {
    return "Run now";
  }

  if (isEntryTrigger(trigger.type)) {
    const parts = [
      selectedNames(trigger.settings.sections, props.sections),
      selectedNames(trigger.settings.entryTypes, props.entryTypes),
      selectedNames(trigger.settings.sites, props.sites),
    ].filter((part) => part !== "");

    return parts.length > 0 ? parts.join(" · ") : "All entries";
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
 * Resolves selected option IDs into a comma-separated label list.
 */
function selectedNames(ids: number[], options: Option[]): string {
  if (ids.length === 0) {
    return "";
  }

  return ids.map((id) => options.find((option) => option.id === id)?.name ?? `#${id}`).join(", ");
}

/**
 * Returns whether a trigger is ready or still needs setup.
 */
function triggerStatus(trigger: Trigger): "ok" | "setup" {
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
  return triggerStatus(trigger) === "ok" ? "Ready" : "Needs setup";
}

/**
 * Clears an entry filter so it matches all items and keeps the "All" checkbox checked.
 */
function clearFilter(
  trigger: Trigger,
  key: "sections" | "entryTypes" | "sites",
  event: Event,
): void {
  trigger.settings[key] = [];
  (event.target as HTMLInputElement).checked = true;
}

/**
 * Toggles an ID inside a trigger's entry filter list.
 */
function toggleFilterId(
  trigger: Trigger,
  key: "sections" | "entryTypes" | "sites",
  id: number,
): void {
  const list = trigger.settings[key];
  const index = list.indexOf(id);

  if (index === -1) {
    list.push(id);
  } else {
    list.splice(index, 1);
  }
}

/**
 * Adds a new trigger to the pipeline and selects it.
 */
function addTrigger(): void {
  const trigger = createTrigger("manual");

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
 * Returns the display details of a step type.
 */
function describe(type: string): StepType {
  return stepTypes.find((step) => step.type === type) ?? stepTypes[0];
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
  return fieldsByType[step.type] ?? [];
}

/**
 * Returns why a step's handle cannot be used, or null when it can.
 */
function handleError(step: Step): string | null {
  if (!/^[A-Za-z_]\w*$/.test(step.handle)) {
    return "A handle needs letters, numbers and underscores, and cannot start with a number.";
  }

  return pipeline.steps.some((other) => other !== step && other.handle === step.handle)
    ? "Another step already uses this handle."
    : null;
}

/**
 * Returns the status text of a step node.
 */
function statusLabel(index: number): string {
  const status = statuses.value[index];

  if (status === "error") {
    return handleError(pipeline.steps[index]) ? "Invalid handle" : "Broken reference";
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
  const target = event.target as Element;

  if (event.button === 0 && canvas.value && !target.closest("button, .menu")) {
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
  if (adding.value !== null && !(event.target as Element).closest(".menu, .add")) {
    adding.value = null;
  }
}

onMounted(() => {
  document.addEventListener("click", closeOnOutsideClick);
  document.addEventListener("mousemove", movePan);
  document.addEventListener("mouseup", endPan);
  window.addEventListener("resize", refitCanvas);
  fitCanvas();
});

onBeforeUnmount(() => {
  document.removeEventListener("click", closeOnOutsideClick);
  document.removeEventListener("mousemove", movePan);
  document.removeEventListener("mouseup", endPan);
  window.removeEventListener("resize", refitCanvas);
});

/**
 * Returns the steps a step's settings read from that are not earlier in the pipeline.
 */
function brokenRefs(step: Step, index: number): string[] {
  const earlier = new Set(pipeline.steps.slice(0, index).map((other) => other.handle));

  const refs = Object.values(step.settings).flatMap((value) =>
    [...value.matchAll(/\{[{%][^]*?[}%]\}/g)].flatMap((tag) =>
      [...tag[0].matchAll(/(?<![\w.])steps\.(\w+)/g)].map((match) => match[1]),
    ),
  );

  return [...new Set(refs.filter((handle) => !earlier.has(handle)))];
}

/**
 * Appends a data token to a setting of the selected step and closes the list.
 */
function insertToken(key: string, token: string): void {
  if (selectedStep.value) {
    selectedStep.value.settings[key] = `${selectedStep.value.settings[key] ?? ""}${token}`;
  }

  inserting.value = null;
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
    settings: { ...original.settings },
  };

  pipeline.steps.splice(index + 1, 0, copy);
  selected.value = copy.id;
}

/**
 * Builds a handle from the step type, numbered from 2 only when another step already uses it.
 */
function newHandle(type: string): string {
  const base = type.toLowerCase().replaceAll(" ", "_");
  const used = new Set(pipeline.steps.map((step) => step.handle));
  let handle = base;
  let number = 1;

  while (used.has(handle)) {
    number++;
    handle = `${base}_${number}`;
  }

  return handle;
}

/**
 * Inserts a new step of the given type at a position and selects it.
 */
function addStep(type: string, position: number): void {
  const step = { id: crypto.randomUUID(), type, handle: newHandle(type), settings: {} };

  pipeline.steps.splice(position, 0, step);
  selected.value = step.id;
  adding.value = null;
  void focusAfterRender(`[data-step="${step.id}"]`);
}

/**
 * Removes a step and clears the selection.
 */
function removeStep(id: string): void {
  pipeline.steps.splice(
    pipeline.steps.findIndex((step) => step.id === id),
    1,
  );
  selected.value = null;
}

/**
 * Moves a step one place up or down and announces its new position.
 */
function moveStep(index: number, direction: -1 | 1): void {
  const target = index + direction;

  if (target < 0 || target >= pipeline.steps.length) {
    return;
  }

  const [step] = pipeline.steps.splice(index, 1);

  pipeline.steps.splice(target, 0, step);
  announcement.value = `${step.type} moved to position ${target + 1} of ${pipeline.steps.length}`;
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
 * Highlights a connector slot as a drop target unless dropping there would not move the step.
 */
function overSlot(slot: number): void {
  const from = dragging.value;

  dropSlot.value = from !== null && (slot === from || slot === from + 1) ? null : slot;
}

/**
 * Moves the dragged step to a connector slot.
 */
function dropAt(slot: number): void {
  if (dragging.value !== null) {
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
</script>

<template>
  <div ref="page" class="page">
    <div class="bar">
      <craft-input v-model="pipeline.name" class="name" placeholder="Pipeline name" />
      <div class="controls">
        <label class="enabled">
          <craft-switch
            :checked="pipeline.enabled"
            @change="pipeline.enabled = $event.target.checked"
          />
          Enabled
        </label>
        <span v-if="attention > 0" class="attention">
          {{ attention }} {{ attention === 1 ? "step needs" : "steps need" }} attention
        </span>
        <craft-button :href="indexUrl">Cancel</craft-button>
        <craft-button type="button" variant="primary" disabled>Save</craft-button>
      </div>
    </div>
    <div class="body">
      <div ref="canvas" class="canvas" @mousedown="startPan" @click="onCanvasClick">
        <div class="triggers">
          <button
            v-for="trigger in pipeline.triggers"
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
              <span class="kind">Trigger</span>
              <span class="label">{{ describeTrigger(trigger.type).label }}</span>
              <span class="about">{{ triggerSummary(trigger) }}</span>
            </span>
            <span
              class="status"
              role="img"
              :aria-label="triggerStatusLabel(trigger)"
              :class="`is-${triggerStatus(trigger)}`"
              :title="triggerStatusLabel(trigger)"
            />
          </button>
          <button type="button" class="add-trigger" @click="addTrigger">
            <craft-icon name="plus" />
            Add trigger
          </button>
        </div>
        <template v-for="index in slots" :key="pipeline.steps[index]?.id ?? 'end'">
          <div
            class="connector"
            :class="{ drop: dropSlot === index }"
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
              <template v-for="group in groups" :key="group">
                <template v-if="matches.some((step) => step.group === group)">
                  <p class="group">{{ group }}</p>
                  <button
                    v-for="step in matches.filter((match) => match.group === group)"
                    :key="step.type"
                    type="button"
                    class="option"
                    @click="addStep(step.type, index)"
                  >
                    <span class="tile small" :class="`tone-${step.group.toLowerCase()}`">
                      <craft-icon :name="step.icon" />
                    </span>
                    <span class="text">
                      <span class="option-label">{{ step.type }}</span>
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
            }"
            @click="selected = pipeline.steps[index].id"
            @keydown="onNodeKey($event, index)"
            @dragstart="dragging = index"
            @dragend="endDrag"
          >
            <span
              class="tile"
              :class="`tone-${describe(pipeline.steps[index].type).group.toLowerCase()}`"
            >
              <craft-icon :name="describe(pipeline.steps[index].type).icon" />
            </span>
            <span class="text">
              <span class="label">{{ pipeline.steps[index].type }}</span>
              <span class="about">{{ describe(pipeline.steps[index].type).about }}</span>
              <span class="kind">{{ pipeline.steps[index].handle }}</span>
            </span>
            <span
              class="status"
              role="img"
              :aria-label="statusLabel(index)"
              :class="`is-${statuses[index]}`"
              :title="statusLabel(index)"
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
              <craft-field label="Runs when">
                <select slot="input" v-model="selectedTrigger.type" class="native">
                  <option v-for="trigger in triggers" :key="trigger.value" :value="trigger.value">
                    {{ trigger.label }}
                  </option>
                </select>
              </craft-field>
              <template v-if="isEntryTrigger(selectedTrigger.type)">
                <craft-field
                  v-for="filter in entryFilters"
                  :key="filter.key"
                  :label="filter.label"
                  :help-text="filter.help"
                >
                  <div slot="input" class="checklist">
                    <label class="choice">
                      <input
                        type="checkbox"
                        :checked="selectedTrigger.settings[filter.key].length === 0"
                        @change="clearFilter(selectedTrigger, filter.key, $event)"
                      />
                      {{ filter.allLabel }}
                    </label>
                    <label v-for="option in filter.options" :key="option.id" class="choice">
                      <input
                        type="checkbox"
                        :checked="selectedTrigger.settings[filter.key].includes(option.id)"
                        @change="toggleFilterId(selectedTrigger, filter.key, option.id)"
                      />
                      {{ option.name }}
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
                    type="number"
                    min="1"
                    max="31"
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
                    placeholder="0 9 * * *"
                  />
                </craft-field>
              </template>
              <p v-else class="hint">Runs when started manually from the control panel.</p>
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
              <p v-for="handle in selectedBroken" :key="handle" class="problem">
                Reads steps.{{ handle }}, which is not an earlier step.
              </p>
              <div v-for="field in fieldsFor(selectedStep)" :key="field.key" class="setting">
                <craft-field :label="field.label" :required="!field.optional">
                  <craft-input slot="input" v-model="selectedStep.settings[field.key]" />
                </craft-field>
                <button
                  v-if="!field.plain"
                  type="button"
                  class="insert"
                  @click="inserting = inserting === field.key ? null : field.key"
                >
                  Insert data
                </button>
                <div v-if="inserting === field.key" class="tokens">
                  <button
                    v-for="token in tokens"
                    :key="token"
                    type="button"
                    class="token"
                    @click="insertToken(field.key, token)"
                  >
                    {{ token }}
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
                  :disabled="selectedIndex === 0"
                  @click="moveStep(selectedIndex, -1)"
                >
                  <craft-icon name="arrow-up" /> Move up
                </craft-button>
                <craft-button
                  type="button"
                  :disabled="selectedIndex === pipeline.steps.length - 1"
                  @click="moveStep(selectedIndex, 1)"
                >
                  <craft-icon name="arrow-down" /> Move down
                </craft-button>
              </div>
              <craft-button type="button" @click="duplicateStep(selectedIndex)">
                <craft-icon name="copy" /> Duplicate
              </craft-button>
              <craft-button type="button" variant="danger" @click="removeStep(selectedStep.id)">
                Remove step
              </craft-button>
            </template>
          </div>
        </template>
        <p v-else class="hint">Select a node to edit it, or press + to add a step.</p>
      </aside>
    </div>
    <craft-visually-hidden role="status" aria-live="polite">{{
      announcement
    }}</craft-visually-hidden>
  </div>
</template>

<style scoped>
.page {
  padding: 1.5rem;
}

.bar {
  display: grid;
  grid-template-columns: 1fr 20rem;
  align-items: center;
  gap: 1rem;
  padding-block-end: 1rem;
}

.controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
}

.enabled {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.body {
  display: grid;
  grid-template-columns: 1fr 20rem;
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
  padding: 2rem 1rem;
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

.tile {
  display: grid;
  flex: none;
  place-items: center;
  width: 2.5rem;
  height: 2.5rem;
  --c-icon-size: 1.25rem;
  border-radius: 8px;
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

.add {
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
.add:focus-visible {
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
  display: flex;
  flex-direction: column;
  gap: 1rem;
  padding: 1rem;
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: var(--c-radius-lg);
  box-shadow: var(--c-shadow-sm);
}

.head {
  display: flex;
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
  font-size: 0.85rem;
  color: var(--c-color-warning-on-quiet);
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

.setting {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.insert {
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
  flex-direction: column;
  gap: 1rem;
}

.hint {
  color: var(--c-text-quiet);
}

.triggers {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  align-items: stretch;
  gap: 0.75rem;
}

.add-trigger {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.4rem;
  padding: 0.75rem 1rem;
  color: var(--c-text-quiet);
  background: var(--c-surface-raised);
  border: 2px dashed var(--c-color-neutral-border-normal);
  border-radius: var(--c-radius-lg);
  cursor: pointer;
}

.add-trigger:hover,
.add-trigger:focus-visible {
  color: var(--c-text-normal);
  border-color: var(--c-color-accent-border-loud);
}

.checklist {
  display: flex;
  flex-direction: column;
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
