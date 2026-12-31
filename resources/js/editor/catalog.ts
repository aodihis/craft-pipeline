import type {
  CacheTarget,
  CustomTriggerDefinition,
  DelayUnit,
  Field,
  FieldKind,
  ScheduleFrequency,
  Step,
  StepType,
  TriggerDefinition,
  TriggerType,
} from "./types";

export const triggers: TriggerDefinition[] = [
  { value: "entryCreated", label: "Entry created", icon: "bolt" },
  { value: "entrySaved", label: "Entry saved", icon: "bolt" },
  { value: "entryRemoved", label: "Entry removed", icon: "trash" },
  { value: "assetSaved", label: "Asset saved", icon: "image" },
  { value: "userCreated", label: "User created", icon: "user-plus" },
  { value: "userSaved", label: "User saved", icon: "user" },
  { value: "schedule", label: "Schedule", icon: "clock" },
  { value: "manual", label: "Manual", icon: "hand" },
];

export const scheduleFrequencies: { value: ScheduleFrequency; label: string }[] = [
  { value: "once", label: "Once at date and time" },
  { value: "hourly", label: "Every hour" },
  { value: "daily", label: "Every day" },
  { value: "weekly", label: "Every week" },
  { value: "monthly", label: "Every month" },
  { value: "cron", label: "Custom cron" },
];

export const weekdays = [
  "Sunday",
  "Monday",
  "Tuesday",
  "Wednesday",
  "Thursday",
  "Friday",
  "Saturday",
];

export const cacheTargets: { value: CacheTarget; label: string }[] = [
  { value: "template", label: "Template caches" },
  { value: "graphql", label: "GraphQL caches" },
  { value: "elements", label: "Element caches" },
  { value: "transformIndexes", label: "Asset transform indexes" },
  { value: "compiledTemplates", label: "Compiled templates" },
  { value: "compiledViews", label: "Compiled views" },
];

export const delayUnits: { value: DelayUnit; label: string }[] = [
  { value: "seconds", label: "Seconds" },
  { value: "minutes", label: "Minutes" },
  { value: "hours", label: "Hours" },
  { value: "days", label: "Days" },
];

export const stepTypes: StepType[] = [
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
    type: "delay",
    label: "Delay",
    icon: "clock",
    group: "Logic",
    about: "Pause for a duration or until a time",
  },
  {
    type: "runPipeline",
    label: "Run pipeline",
    icon: "play",
    group: "Logic",
    about: "Queue another pipeline asynchronously",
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
    type: "findUsers",
    label: "Find users",
    icon: "users",
    group: "Users",
    about: "Look up users to use",
  },
  {
    type: "updateUser",
    label: "Update user",
    icon: "user",
    group: "Users",
    about: "Update a user's profile, groups, or status",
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
  {
    type: "clearCache",
    label: "Clear cache",
    icon: "arrows-rotate",
    group: "System",
    about: "Invalidate Craft caches and tags",
  },
];

export const groups = ["Logic", "Entries", "Users", "AI", "Connect", "System"];

export const outputsByType: Record<string, string[]> = {
  continueIf: ["passed"],
  loopStart: ["items", "count"],
  loopEnd: ["iterations", "skipped"],
  delay: ["seconds", "resumeAt", "delayed", "resumedAt", "note"],
  runPipeline: ["pipelineId", "pipelineName", "triggerHandle", "runId", "status", "dispatched"],
  clearCache: ["targets", "tags", "cleared"],
  findEntries: ["entries", "ids", "count"],
  createEntry: ["entryId", "draftId"],
  updateEntry: ["entryId", "draftId"],
  deleteEntry: ["entryId", "hardDelete", "deleted"],
  updateAsset: ["assetId", "title", "alt", "filename", "url"],
  findUsers: ["users", "ids", "count"],
  updateUser: ["userId", "username", "email", "fullName", "status", "groups"],
  agent: ["text"],
  aiImage: ["assetId", "filename", "volume", "folder", "url"],
  httpRequest: ["status", "headers", "body"],
};

export const fieldsByType: Record<string, Field[]> = {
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
  delay: [],
  runPipeline: [],
  clearCache: [],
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
  findUsers: [],
  updateUser: [],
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

export const reservedHandles = new Set(["loop", "true", "false", "null"]);

export const twigToggleKinds = new Set<FieldKind>([
  "lightswitch",
  "select",
  "multiSelect",
  "date",
  "time",
  "color",
  "number",
]);

/**
 * Converts a step group name into a safe CSS tone suffix.
 */
export function groupTone(group: string): string {
  return group
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");
}

/**
 * Returns the display details of a built-in or custom trigger type.
 */
export function describeTrigger(
  type: TriggerType,
  customTriggers: CustomTriggerDefinition[] = [],
): TriggerDefinition {
  const builtIn = triggers.find((trigger) => trigger.value === type);

  if (builtIn) {
    return builtIn;
  }

  const custom = customTriggers.find((trigger) => trigger.type === type);

  if (custom) {
    return {
      value: custom.type,
      label: custom.label,
      icon: custom.icon || "bolt",
      about: custom.about,
    };
  }

  return {
    value: type,
    label: type,
    icon: "bolt",
  };
}

/**
 * Returns whether a trigger type is one of the plugin's built-in triggers.
 */
export function isBuiltInTrigger(type: TriggerType): boolean {
  return triggers.some((trigger) => trigger.value === type);
}

/**
 * Returns whether a trigger type listens to entry events.
 */
export function isEntryTrigger(type: TriggerType): boolean {
  return type === "entryCreated" || type === "entrySaved" || type === "entryRemoved";
}

/**
 * Returns whether a trigger type listens to user events.
 */
export function isUserTrigger(type: TriggerType): boolean {
  return type === "userCreated" || type === "userSaved";
}

/**
 * Returns whether a step creates or updates Craft entries.
 */
export function isEntryWriteStep(step: Step): boolean {
  return step.type === "createEntry" || step.type === "updateEntry";
}
