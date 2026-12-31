export interface Option {
  id: number;
  name: string;
  handle: string;
}

export interface PipelineOption {
  id: number;
  uid: string;
  name: string;
  enabled: boolean;
  manualTriggers: string[];
}

export type CacheTarget =
  | "template"
  | "graphql"
  | "elements"
  | "transformIndexes"
  | "compiledTemplates"
  | "compiledViews";

export type DelayUnit = "seconds" | "minutes" | "hours" | "days";

export interface SectionOption extends Option {
  type?: "single" | "channel" | "structure";
  entryTypeIds?: number[];
}

export type FieldKind =
  | "text"
  | "multiline"
  | "richtext"
  | "number"
  | "lightswitch"
  | "date"
  | "time"
  | "color"
  | "select"
  | "multiSelect"
  | "relation"
  | "link"
  | "table"
  | "matrix"
  | "json";

export interface FieldChoice {
  label: string;
  value: string;
}

export interface TableColumnOption {
  handle: string;
  heading: string;
}

export interface MatrixEntryTypeOption {
  handle: string;
  name: string;
  hasTitleField: boolean;
  fields: EntryFieldOption[];
}

export interface EntryFieldOption {
  handle: string;
  name: string;
  type?: string;
  kind?: FieldKind;
  options?: FieldChoice[];
  columns?: TableColumnOption[];
  entryTypes?: MatrixEntryTypeOption[];
  relationType?: "assets" | "entries" | "users";
}

export interface EntryTypeOption extends Option {
  hasTitleField?: boolean;
  fields?: EntryFieldOption[];
}

export interface DataGroup {
  label: string;
  hint?: string;
  paths: string[];
}

export interface EnvVarOption {
  name: string;
  hint: string;
}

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

export type BuiltInTriggerType =
  | "entryCreated"
  | "entrySaved"
  | "entryRemoved"
  | "assetSaved"
  | "userCreated"
  | "userSaved"
  | "schedule"
  | "manual";

export type TriggerType = string;

export type ScheduleFrequency = "once" | "hourly" | "daily" | "weekly" | "monthly" | "cron";

export interface TriggerSettings {
  sections: number[];
  entryTypes: number[];
  sites: number[];
  volumes: number[];
  groups: number[];
  changedFields: string[];
  frequency: ScheduleFrequency;
  runAt: string;
  time: string;
  dayOfWeek: number;
  dayOfMonth: number;
  cron: string;
  [key: string]: unknown;
}

export interface Trigger {
  id: string;
  savedId: number | null;
  handle: string;
  type: TriggerType;
  settings: TriggerSettings;
}

export interface SavedTrigger {
  id?: number | null;
  handle?: string;
  type: TriggerType;
  settings?: Partial<TriggerSettings>;
}

export interface SavedStep {
  handle: string;
  type: string;
  settings?: Record<string, unknown>;
}

export interface SavedPipeline {
  id: number;
  name: string;
  enabled: boolean;
  pausedAt?: string | null;
  pausedReason?: string | null;
  triggers: SavedTrigger[];
  steps: SavedStep[];
}

export interface DryRunStep {
  handle: string;
  status: string | null;
  input: Record<string, unknown> | null;
  output: Record<string, unknown> | null;
  error: string | null;
  tokens: number | null;
  durationMs: number | null;
}

export interface DryRunResult {
  id: number;
  status: string;
  dryRun: boolean;
  error: string | null;
  steps: DryRunStep[];
}

export interface TriggerDefinition {
  value: TriggerType;
  label: string;
  icon: string;
  about?: string;
}

export interface Step {
  id: string;
  type: string;
  handle: string;
  settings: Record<string, unknown>;
}

export interface Field {
  key: string;
  label: string;
  type?: "text" | "textarea" | "number" | "select" | "checkbox";
  plain?: boolean;
  optional?: boolean;
  editor?: "expression" | "template";
  options?: { value: string; label: string }[];
  help?: string;
}

export interface EditorTarget {
  key: string;
  label: string;
  editor: "expression" | "template";
}

export interface StepType {
  type: string;
  label: string;
  icon: string;
  group: string;
  about: string;
}

export interface CustomStepDefinition {
  type: string;
  label: string;
  icon?: string;
  group?: string;
  about?: string;
  fields?: Field[];
  outputs?: string[];
}

export interface CustomTriggerDefinition {
  type: string;
  label: string;
  icon?: string;
  about?: string;
  defaultHandle?: string;
  fields?: Field[];
  outputs?: string[];
}
