<script setup lang="ts">
import { computed, ref } from "vue";
import { describeTrigger, isUserTrigger } from "../editor/catalog";
import { csrfHeaders } from "../editor/utils";
import type { CustomTriggerDefinition, DryRunResult, Option, Trigger } from "../editor/types";

const props = withDefaults(
  defineProps<{
    mode: "dry" | "live" | null;
    runUrl: string | null;
    dryRunUrl: string | null;
    triggers: Trigger[];
    sites: Option[];
    hasAgentStep: boolean;
    customTriggers?: CustomTriggerDefinition[];
  }>(),
  {
    customTriggers: () => [],
  },
);

const dryRunEntryId = ref("");
const dryRunUserId = ref("");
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
  props.triggers.filter((trigger) => trigger.type === "manual"),
);

const hasManualTrigger = computed(() => manualTriggers.value.length > 0);

const selectedDryRunTrigger = computed(() => {
  if (dryRunTriggerHandle.value !== "") {
    return (
      props.triggers.find((trigger) => trigger.handle === dryRunTriggerHandle.value) ??
      props.triggers[0]
    );
  }

  return props.triggers[0];
});

const isUserDryRunTrigger = computed(
  () =>
    selectedDryRunTrigger.value !== undefined && isUserTrigger(selectedDryRunTrigger.value.type),
);

/**
 * Parses an optional positive integer ID from a text or number input value.
 */
function parsePositiveId(raw: string): number | null {
  const trimmed = String(raw).trim();
  const parsed = trimmed !== "" ? Number(trimmed) : null;

  return parsed !== null && Number.isInteger(parsed) && parsed > 0 ? parsed : null;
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

  const body: Record<string, unknown> = isUserDryRunTrigger.value
    ? { userId: parsePositiveId(dryRunUserId.value) }
    : { entryId: parsePositiveId(dryRunEntryId.value) };

  const siteId = parsePositiveId(dryRunSiteId.value);

  if (siteId !== null) {
    body.siteId = siteId;
  }

  if (
    dryRunTriggerHandle.value !== "" &&
    props.triggers.some((trigger) => trigger.handle === dryRunTriggerHandle.value)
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
</script>

<template>
  <section v-if="mode === 'live' && runUrl && hasManualTrigger" class="dry-run run-now">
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
  <section v-if="mode === 'dry' && dryRunUrl" class="dry-run">
    <div class="dry-run-bar">
      <label v-if="triggers.length > 1" class="dry-run-entry">
        Trigger
        <select v-model="dryRunTriggerHandle" class="native-input dry-run-trigger">
          <option value="">Default ({{ triggers[0].handle }})</option>
          <option v-for="trigger in triggers" :key="trigger.id" :value="trigger.handle">
            {{ describeTrigger(trigger.type, customTriggers).label }} ({{ trigger.handle }})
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
      <label v-if="isUserDryRunTrigger" class="dry-run-entry">
        User ID (optional)
        <input
          v-model="dryRunUserId"
          type="number"
          min="1"
          class="native-input dry-run-user-id"
          placeholder="e.g. 1"
        />
      </label>
      <label v-else class="dry-run-entry">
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
</template>

<style scoped>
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

.problem {
  margin: 0;
  padding: 0.5rem 0.6rem;
  font-size: 0.85rem;
  color: var(--c-color-danger-on-quiet);
  background: var(--c-color-danger-fill-quiet);
  border-radius: 6px;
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

.kind,
.about {
  font-size: 0.75rem;
  color: var(--c-text-quiet);
}

.kind {
  font-family: ui-monospace, monospace;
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
