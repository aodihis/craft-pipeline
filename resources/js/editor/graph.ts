import {
  cacheTargets,
  isBuiltInTrigger,
  isEntryTrigger,
  isUserTrigger,
  reservedHandles,
  weekdays,
} from "./catalog";
import { findOptionByRef } from "./utils";
import type {
  AiConfigOptions,
  CustomTriggerDefinition,
  EntryTypeOption,
  Field,
  Option,
  PipelineOption,
  SectionOption,
  Step,
  Trigger,
  TriggerSettings,
  TriggerType,
} from "./types";

const allowedCacheTargetSet = new Set<string>(cacheTargets.map((target) => target.value));

/**
 * Returns the default snake_case handle for a built-in or custom trigger type.
 */
export function defaultTriggerHandle(
  type: TriggerType,
  customTriggers: CustomTriggerDefinition[] = [],
): string {
  switch (type) {
    case "entryCreated":
      return "entry_created";
    case "entrySaved":
      return "entry_saved";
    case "entryRemoved":
      return "entry_removed";
    case "assetSaved":
      return "asset_saved";
    case "userCreated":
      return "user_created";
    case "userSaved":
      return "user_saved";
    case "schedule":
      return "schedule";
    case "manual":
      return "manual";
  }

  const custom = customTriggers.find((item) => item.type === type);

  if (custom?.defaultHandle && custom.defaultHandle.trim() !== "") {
    return custom.defaultHandle.trim();
  }

  const source = custom?.label || type;

  const raw = source
    .replace(/([a-z0-9])([A-Z])/g, "$1_$2")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "_")
    .replace(/^_+|_+$/g, "");

  if (raw === "") {
    return "trigger";
  }

  if (/^\d/.test(raw)) {
    return `trigger_${raw}`;
  }

  return reservedHandles.has(raw) ? `${raw}_trigger` : raw;
}

/**
 * Returns a unique node handle by appending _2, _3, etc. only when already taken.
 */
export function uniqueNodeHandle(base: string, used: Set<string>): string {
  let handle = base;
  let number = 1;

  while (used.has(handle)) {
    number++;
    handle = `${base}_${number}`;
  }

  return handle;
}

/**
 * Filters an unknown value into a numeric ID array.
 */
function numberArray(value: unknown): number[] {
  return Array.isArray(value)
    ? value.filter((item): item is number => typeof item === "number")
    : [];
}

/**
 * Filters an unknown value into a string array.
 */
function stringArray(value: unknown): string[] {
  return Array.isArray(value)
    ? value.filter((item): item is string => typeof item === "string")
    : [];
}

/**
 * Normalizes trigger settings for the given trigger type without polluting custom triggers.
 */
export function normalizeTriggerSettings(
  type: TriggerType,
  settings?: Partial<TriggerSettings>,
): TriggerSettings {
  if (!isBuiltInTrigger(type)) {
    return { ...settings } as TriggerSettings;
  }

  return {
    sections: numberArray(settings?.sections),
    entryTypes: numberArray(settings?.entryTypes),
    sites: numberArray(settings?.sites),
    volumes: numberArray(settings?.volumes),
    groups: numberArray(settings?.groups),
    changedFields: stringArray(settings?.changedFields),
    frequency: typeof settings?.frequency === "string" ? settings.frequency : "once",
    runAt: typeof settings?.runAt === "string" ? settings.runAt : "",
    time: typeof settings?.time === "string" ? settings.time : "09:00",
    dayOfWeek: typeof settings?.dayOfWeek === "number" ? settings.dayOfWeek : 1,
    dayOfMonth: typeof settings?.dayOfMonth === "number" ? settings.dayOfMonth : 1,
    cron: typeof settings?.cron === "string" ? settings.cron : "",
  };
}

/**
 * Creates a trigger with a unique ID, handle and default settings.
 */
export function createTrigger(
  type: TriggerType = "manual",
  savedId: number | null = null,
  settings?: Partial<TriggerSettings>,
  handle?: string,
  customTriggers: CustomTriggerDefinition[] = [],
): Trigger {
  return {
    id: crypto.randomUUID(),
    savedId,
    handle: handle && handle.trim() !== "" ? handle : defaultTriggerHandle(type, customTriggers),
    type,
    settings: normalizeTriggerSettings(type, settings),
  };
}

/**
 * Returns why a node's handle cannot be used, or null when it can.
 */
export function handleError(
  node: { id: string; handle: string },
  handleCounts: Map<string, number>,
): string | null {
  if (!/^[A-Za-z_]\w*$/.test(node.handle)) {
    return "A handle needs letters, numbers and underscores, and cannot start with a number.";
  }

  if (reservedHandles.has(node.handle.toLowerCase())) {
    return `"${node.handle}" is reserved and cannot be used as a handle.`;
  }

  return (handleCounts.get(node.handle) ?? 0) > 1
    ? "Another trigger or step already uses this handle."
    : null;
}

/**
 * Returns entry types belonging to a trigger's selected sections.
 */
export function triggerEntryTypes(
  trigger: Trigger,
  sections: SectionOption[],
  entryTypes: EntryTypeOption[],
): EntryTypeOption[] {
  const allowedIds = new Set(
    sections
      .filter((section) => trigger.settings.sections.includes(section.id))
      .flatMap((section) => section.entryTypeIds ?? []),
  );

  return entryTypes.filter((entryType) => allowedIds.has(entryType.id));
}

/**
 * Returns whether a day of month is an integer from 1 to 31.
 */
export function isValidDayOfMonth(day: number): boolean {
  return Number.isInteger(day) && day >= 1 && day <= 31;
}

/**
 * Resolves selected option IDs into option objects for display.
 */
export function selectedOptions(ids: number[], options: Option[]): Option[] {
  return ids.map(
    (id) => options.find((option) => option.id === id) ?? { id, name: `#${id}`, handle: "" },
  );
}

/**
 * Resolves selected option IDs into a comma-separated label list.
 */
export function selectedNames(ids: number[], options: Option[]): string {
  return selectedOptions(ids, options)
    .map((option) => option.name)
    .join(", ");
}

/**
 * Returns a short human-readable summary of a trigger's settings.
 */
export function triggerSummary(
  trigger: Trigger,
  options: {
    sections: SectionOption[];
    entryTypes: EntryTypeOption[];
    sites: Option[];
    volumes: Option[];
    userGroups?: Option[];
  },
  customTriggers: CustomTriggerDefinition[] = [],
): string {
  if (trigger.type === "manual") {
    return "Run now";
  }

  if (trigger.type === "assetSaved") {
    return trigger.settings.volumes.length > 0
      ? selectedNames(trigger.settings.volumes, options.volumes)
      : "All volumes";
  }

  if (trigger.type === "userCreated") {
    return "All users";
  }

  if (trigger.type === "userSaved") {
    return trigger.settings.groups.length > 0
      ? selectedNames(trigger.settings.groups, options.userGroups ?? [])
      : "All users";
  }

  if (isEntryTrigger(trigger.type)) {
    if (trigger.settings.sections.length === 0) {
      return "Select a section";
    }

    const parts = [
      selectedNames(trigger.settings.sections, options.sections),
      selectedNames(trigger.settings.entryTypes, options.entryTypes),
      selectedNames(trigger.settings.sites, options.sites),
    ].filter((part) => part !== "");

    return parts.join(" · ");
  }

  if (trigger.type === "schedule") {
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

  const custom = customTriggers.find((item) => item.type === trigger.type);

  if (custom) {
    const values: string[] = [];

    for (const field of custom.fields ?? []) {
      const raw = trigger.settings[field.key];

      if (field.type === "checkbox") {
        if (raw === true) {
          values.push(field.label);
        }
      } else if (field.options && typeof raw === "string" && raw.trim() !== "") {
        const match = field.options.find((option) => option.value === raw);

        values.push(match?.label ?? raw);
      } else if (typeof raw === "string" && raw.trim() !== "") {
        values.push(raw.trim());
      } else if (typeof raw === "number") {
        values.push(String(raw));
      }
    }

    if (values.length > 0) {
      return values.slice(0, 2).join(" · ");
    }

    if (custom.about && custom.about.trim() !== "") {
      return custom.about.trim();
    }

    return (custom.fields ?? []).some((field) => isFieldMissing(trigger, field))
      ? "Needs setup"
      : "Ready";
  }

  return "Custom trigger";
}

/**
 * Returns whether a trigger is ready, needs setup, or has an invalid handle.
 */
export function triggerStatus(
  trigger: Trigger,
  handleCounts: Map<string, number>,
  customTriggers: CustomTriggerDefinition[] = [],
): "ok" | "setup" | "error" {
  if (handleError(trigger, handleCounts)) {
    return "error";
  }

  if (trigger.type === "manual" || trigger.type === "assetSaved" || isUserTrigger(trigger.type)) {
    return "ok";
  }

  if (isEntryTrigger(trigger.type)) {
    return trigger.settings.sections.length > 0 ? "ok" : "setup";
  }

  if (trigger.type === "schedule") {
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

  const custom = customTriggers.find((item) => item.type === trigger.type);

  if (!custom?.fields || custom.fields.length === 0) {
    return "ok";
  }

  return custom.fields.some((field) => isFieldMissing(trigger, field)) ? "setup" : "ok";
}

/**
 * Returns the status text of a trigger node.
 */
export function triggerStatusLabel(
  trigger: Trigger,
  handleCounts: Map<string, number>,
  customTriggers: CustomTriggerDefinition[] = [],
): string {
  const status = triggerStatus(trigger, handleCounts, customTriggers);

  if (status === "error") {
    return "Invalid handle";
  }

  return status === "ok" ? "Ready" : "Needs setup";
}

/**
 * Serializes a trigger's settings to only the fields relevant to its type.
 */
export function serializeTriggerSettings(
  trigger: Trigger,
  customTriggers: CustomTriggerDefinition[] = [],
): Record<string, unknown> {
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

  if (trigger.type === "userCreated") {
    return {};
  }

  if (trigger.type === "userSaved") {
    const payload: Record<string, unknown> = {};

    if (trigger.settings.groups.length > 0) {
      payload.groups = [...trigger.settings.groups];
    }

    if (trigger.settings.changedFields.length > 0) {
      payload.changedFields = [...trigger.settings.changedFields];
    }

    return payload;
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

  if (trigger.type === "manual") {
    return {};
  }

  const custom = customTriggers.find((item) => item.type === trigger.type);
  const declaredKeys = new Set((custom?.fields ?? []).map((field) => field.key));
  const payload: Record<string, unknown> = {};

  for (const [key, value] of Object.entries(trigger.settings)) {
    if (declaredKeys.size > 0 && !declaredKeys.has(key)) {
      continue;
    }

    if (value === undefined || value === null || value === "") {
      continue;
    }

    payload[key] = value;
  }

  return payload;
}

/**
 * Returns whether a step type is a loop boundary node.
 */
export function isLoopStep(type: string): boolean {
  return type === "loopStart" || type === "loopEnd";
}

/**
 * Returns indices of unpaired or nested loop boundary steps.
 */
export function findInvalidLoopIndices(steps: Step[]): Set<number> {
  const invalid = new Set<number>();
  let openStart: number | null = null;

  for (let index = 0; index < steps.length; index++) {
    const type = steps[index].type;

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
    } else if (type === "delay" && openStart !== null) {
      invalid.add(index);
    }
  }

  if (openStart !== null) {
    invalid.add(openStart);
  }

  return invalid;
}

/**
 * Returns whether each connector slot falls inside an open loop block.
 */
export function computeLoopSlotInside(steps: Step[]): boolean[] {
  const flags: boolean[] = [];
  let depth = 0;

  for (let slot = 0; slot <= steps.length; slot++) {
    flags.push(depth > 0);

    if (slot < steps.length) {
      const type = steps[slot].type;

      if (type === "loopStart") {
        depth++;
      } else if (type === "loopEnd" && depth > 0) {
        depth--;
      }
    }
  }

  return flags;
}

/**
 * Returns whether every loopStart and loopEnd in the list is properly paired and not nested.
 */
export function hasValidLoops(steps: Step[]): boolean {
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
    } else if (step.type === "delay" && inLoop) {
      return false;
    }
  }

  return !inLoop;
}

/**
 * Finds the index of the matching loopEnd for a loopStart, or loopStart for a loopEnd.
 */
export function matchingLoopPartnerIndex(steps: Step[], index: number): number {
  const step = steps[index];

  if (!step) {
    return -1;
  }

  if (step.type === "loopStart") {
    for (let cursor = index + 1; cursor < steps.length; cursor++) {
      if (steps[cursor].type === "loopEnd") {
        return cursor;
      }
    }
  } else if (step.type === "loopEnd") {
    for (let cursor = index - 1; cursor >= 0; cursor--) {
      if (steps[cursor].type === "loopStart") {
        return cursor;
      }
    }
  }

  return -1;
}

/**
 * Returns whether moving a step by one position preserves valid loop pairing.
 */
export function canMoveStep(steps: Step[], index: number, direction: -1 | 1): boolean {
  const target = index + direction;

  if (target < 0 || target >= steps.length) {
    return false;
  }

  const next = [...steps];
  const [step] = next.splice(index, 1);

  next.splice(target, 0, step);

  return hasValidLoops(next);
}

/**
 * Returns whether dropping a dragged step at a slot moves it and preserves valid loop pairing.
 */
export function canDropAt(steps: Step[], from: number, slot: number): boolean {
  if (slot === from || slot === from + 1) {
    return false;
  }

  const next = [...steps];
  const [step] = next.splice(from, 1);

  next.splice(from < slot ? slot - 1 : slot, 0, step);

  return hasValidLoops(next);
}

/**
 * Extracts top-level property names from either a standard JSON Schema object or shorthand field map.
 */
export function agentSchemaKeys(schema: unknown): string[] {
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
export function schemaPropertyPaths(schema: unknown, prefix: string, depth = 0): string[] {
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
 * Extracts root node handles referenced via `<handle>.` inside Twig tags or expressions.
 */
export function extractStepRefs(value: unknown, isExpression = false): string[] {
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
export function brokenRefs(
  step: Step,
  index: number,
  triggers: Trigger[],
  steps: Step[],
  inLoop: boolean,
  stepFields: Field[],
): string[] {
  const valid = new Set<string>([
    ...triggers.map((trigger) => trigger.handle),
    ...steps.slice(0, index).map((other) => other.handle),
  ]);

  if (inLoop) {
    valid.add("loop");
  }

  const refs = Object.entries(step.settings).flatMap(([key, value]) => {
    if (key === "schema" || key === "responseSchema") {
      return [];
    }

    const isExpression =
      key === "criteriaTwig" ||
      key === "runIf" ||
      stepFields.find((field) => field.key === key)?.editor === "expression";

    return extractStepRefs(value, isExpression);
  });

  return [...new Set(refs.filter((handle) => !valid.has(handle)))];
}

/**
 * Returns whether a node setting has a non-empty value.
 */
export function hasSettingValue(node: { settings: Record<string, unknown> }, key: string): boolean {
  const value = node.settings[key];

  if (typeof value === "string") {
    return value.trim() !== "";
  }

  return value !== undefined && value !== null;
}

/**
 * Reads a node setting as a string for a text input.
 */
export function stringSetting(node: { settings: Record<string, unknown> }, key: string): string {
  const value = node.settings[key];

  if (typeof value === "string") {
    return value;
  }

  return typeof value === "number" ? String(value) : "";
}

/**
 * Returns the inline help text for a step field.
 */
export function fieldHelpText(field: Field): string | undefined {
  if (field.help) {
    return field.help;
  }

  if (
    field.plain ||
    field.type === "checkbox" ||
    field.type === "number" ||
    field.type === "select" ||
    field.options
  ) {
    return undefined;
  }

  return "Supports Twig, e.g. {{ entry_saved.data.entry.title }} or {{ manual.type }}.";
}

/**
 * Returns whether a required node field is missing or invalid.
 */
export function isFieldMissing(
  node: { type: string; settings: Record<string, unknown> },
  field: Field,
): boolean {
  if (field.type === "checkbox") {
    return false;
  }

  if (
    node.type === "loopStart" &&
    field.key === "maxIterations" &&
    hasSettingValue(node, field.key)
  ) {
    const raw = String(node.settings.maxIterations).trim();

    return !/^\d+$/.test(raw) || Number(raw) <= 0;
  }

  return !field.optional && !hasSettingValue(node, field.key);
}

/**
 * Returns whether a Find entries step has a missing or invalid limit.
 */
export function isFindEntriesLimitMissing(step: Step): boolean {
  const limit = Number(step.settings.limit);

  return !Number.isInteger(limit) || limit <= 0;
}

/**
 * Returns whether a Find users step has a missing or out-of-range limit.
 */
export function isFindUsersLimitMissing(step: Step): boolean {
  const limit = Number(step.settings.limit);

  return !Number.isInteger(limit) || limit < 1 || limit > 1000;
}

/**
 * Formats the admin filter summary for a Find users step.
 */
export function findUsersAdminSummary(step: Step): string {
  if (step.settings.admin === true) {
    return "Admins only";
  }

  if (step.settings.admin === false) {
    return "Non-admins only";
  }

  return "Any";
}

/**
 * Formats which profile name fields are configured on an Update user step.
 */
export function updateUserNamesSummary(step: Step): string {
  const parts: string[] = [];

  if (stringSetting(step, "fullName").trim() !== "") {
    parts.push("Full name");
  }

  if (stringSetting(step, "firstName").trim() !== "") {
    parts.push("First name");
  }

  if (stringSetting(step, "lastName").trim() !== "") {
    parts.push("Last name");
  }

  return parts.length > 0 ? parts.join(", ") : "Keep current";
}

/**
 * Formats the user group replacement summary for an Update user step.
 */
export function updateUserGroupsSummary(step: Step, userGroups: Option[]): string {
  const raw = step.settings.groups;

  if (!Object.hasOwn(step.settings, "groups") || raw === null || raw === "") {
    return "Keep current";
  }

  if (Array.isArray(raw)) {
    if (raw.length === 0) {
      return "Remove all groups";
    }

    return raw.map((item) => findOptionByRef(userGroups, item)?.name ?? String(item)).join(", ");
  }

  return String(raw);
}

/**
 * Formats the account status action summary for an Update user step.
 */
export function updateUserStatusSummary(step: Step): string {
  const raw = stringSetting(step, "status").trim();

  if (raw === "") {
    return "Keep current";
  }

  const labels: Record<string, string> = {
    activate: "Activate",
    deactivate: "Deactivate",
    suspend: "Suspend",
    unsuspend: "Unsuspend",
    unlock: "Unlock",
  };

  return labels[raw] ?? raw;
}

/**
 * Returns the selected section option for an entry write step.
 */
export function entryWriteSection(step: Step, sections: SectionOption[]): SectionOption | null {
  const section = findOptionByRef(sections, step.settings.section);

  if (step.type === "createEntry" && section?.type === "single") {
    return null;
  }

  return section;
}

/**
 * Returns the selected entry type option for an entry write step.
 */
export function entryWriteType(
  step: Step,
  sections: SectionOption[],
  entryTypes: EntryTypeOption[],
): EntryTypeOption | null {
  const section = entryWriteSection(step, sections);

  if (!section) {
    return null;
  }

  const allowedIds = new Set(section.entryTypeIds ?? []);
  const available = entryTypes.filter((entryType) => allowedIds.has(entryType.id));

  return findOptionByRef(available, step.settings.entryType);
}

/**
 * Formats the save mode and status summary for an entry write step.
 */
export function entrySaveSummary(step: Step): string {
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
 * Returns the handles of mapped custom fields on an entry write step.
 */
export function mappedFieldHandles(step: Step): string[] {
  const fields = step.settings.fields;

  return fields && typeof fields === "object" && !Array.isArray(fields)
    ? Object.keys(fields as Record<string, unknown>)
    : [];
}

/**
 * Resolves a plural or singular option setting into a comma-separated label list.
 */
export function findScopeSummary<T extends Option>(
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
export function findFiltersSummary(step: Step): string {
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
export function aiProviderSummary(step: Step, config: AiConfigOptions): string {
  const provider = stringSetting(step, "provider").trim();

  if (provider !== "") {
    return provider;
  }

  return config.defaultProvider ? `Craft default (${config.defaultProvider})` : "Craft default";
}

/**
 * Returns a short summary of the model selected on an Agent step.
 */
export function agentModelSummary(step: Step, config: AiConfigOptions): string {
  const model = stringSetting(step, "model").trim();

  if (model !== "") {
    return model;
  }

  if (stringSetting(step, "provider").trim() === "" && config.defaultModel) {
    return `Craft default (${config.defaultModel})`;
  }

  return "Provider default";
}

/**
 * Returns a short summary of the output format configured on an Agent step.
 */
export function agentOutputSummary(step: Step): string {
  const fieldCount = agentSchemaKeys(step.settings.schema).length;

  if (fieldCount > 0) {
    return `JSON (${fieldCount} ${fieldCount === 1 ? "field" : "fields"})`;
  }

  return step.settings.outputFormat === "json" ? "JSON (free-form)" : "Text";
}

/**
 * Returns a short summary of authentication configured on an HTTP request step.
 */
export function httpAuthSummary(step: Step): string {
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
export function httpHeadersSummary(step: Step): string {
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
 * Returns a short summary of the volume selected on an AI image step.
 */
export function aiImageVolumeSummary(step: Step, volumes: Option[]): string {
  const raw = stringSetting(step, "volume").trim();

  if (raw === "") {
    return "";
  }

  const match = volumes.find((volume) => volume.handle === raw || String(volume.id) === raw);

  return match?.name || match?.handle || raw;
}

/**
 * Returns a short summary of the filename and format configured on an AI image step.
 */
export function aiImageFilenameSummary(step: Step): string {
  const name = stringSetting(step, "filename").trim() || "ai-image";
  const format = stringSetting(step, "filenameFormat").trim().toLowerCase();

  return format !== "" && format !== "auto" ? `${name}.${format}` : `${name} (auto)`;
}

/**
 * Parses a positive base-10 integer string, returning null when blank or invalid.
 */
export function parsePositiveInt(value: string): number | null {
  const trimmed = value.trim();

  if (!/^\d+$/.test(trimmed)) {
    return null;
  }

  const parsed = Number(trimmed);

  return parsed > 0 ? parsed : null;
}

/**
 * Returns whether a value is a string containing Twig syntax.
 */
export function isTwigValue(value: unknown): boolean {
  return typeof value === "string" && (value.includes("{{") || value.includes("{%"));
}

/**
 * Returns the allowlisted Craft cache targets currently selected on a Clear cache step.
 */
export function selectedCacheTargets(step: Step): string[] {
  const raw = step.settings.targets;
  let items: unknown[] = [];

  if (Array.isArray(raw)) {
    items = raw;
  } else if (typeof raw === "string") {
    items = raw.split(",");
  }

  const selected: string[] = [];

  for (const item of items) {
    if (typeof item !== "string") {
      continue;
    }

    const trimmed = item.trim();

    if (allowedCacheTargetSet.has(trimmed) && !selected.includes(trimmed)) {
      selected.push(trimmed);
    }
  }

  return selected;
}

/**
 * Returns the custom cache tags string for a Clear cache step.
 */
export function cacheTagsText(step: Step): string {
  const raw = step.settings.tags;

  if (typeof raw === "string") {
    return raw;
  }

  if (Array.isArray(raw)) {
    return raw.filter((item): item is string => typeof item === "string").join(", ");
  }

  return "";
}

/**
 * Returns whether a Clear cache step has neither a valid target nor a custom tag.
 */
export function isClearCacheMissing(step: Step): boolean {
  return selectedCacheTargets(step).length === 0 && cacheTagsText(step).trim() === "";
}

/**
 * Finds a pipeline option by numeric ID or UID string.
 */
export function findPipelineByRef(
  pipelines: PipelineOption[],
  value: unknown,
): PipelineOption | null {
  if (value === null || value === undefined || value === "") {
    return null;
  }

  const numeric = typeof value === "number" ? value : Number(value);

  if (Number.isInteger(numeric) && numeric > 0) {
    return pipelines.find((pipeline) => pipeline.id === numeric) ?? null;
  }

  return typeof value === "string"
    ? (pipelines.find((pipeline) => pipeline.uid === value.trim()) ?? null)
    : null;
}

/**
 * Returns whether a Run pipeline step targets the current pipeline by ID or UID.
 */
export function isSelfPipelineRef(
  step: Step,
  currentPipelineId: number | null,
  pipelines: PipelineOption[],
): boolean {
  if (step.type !== "runPipeline" || currentPipelineId === null) {
    return false;
  }

  const raw = step.settings.pipeline;

  if (raw === null || raw === undefined || raw === "" || isTwigValue(raw)) {
    return false;
  }

  const numeric = typeof raw === "number" ? raw : Number(raw);

  if (Number.isInteger(numeric) && numeric === currentPipelineId) {
    return true;
  }

  return findPipelineByRef(pipelines, raw)?.id === currentPipelineId;
}

/**
 * Formats a Run pipeline step's optional input setting as editable text.
 */
export function runPipelineInputText(step: Step): string {
  const raw = step.settings.input;

  if (typeof raw === "string") {
    return raw;
  }

  if (raw && typeof raw === "object") {
    return JSON.stringify(raw, null, 2);
  }

  return "";
}

/**
 * Returns whether a Delay step is missing a valid duration or timestamp.
 */
export function isDelayMissing(step: Step): boolean {
  if (hasSettingValue(step, "until")) {
    return false;
  }

  if (!hasSettingValue(step, "amount")) {
    return true;
  }

  if (isTwigValue(step.settings.amount)) {
    return false;
  }

  return parsePositiveInt(String(step.settings.amount)) === null;
}
