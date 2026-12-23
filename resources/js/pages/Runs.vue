<script setup lang="ts">
import { ref } from "vue";

interface RunStepRow {
  handle: string;
  status?: string | null;
  input?: Record<string, unknown> | null;
  output?: Record<string, unknown> | null;
  error?: string | null;
  tokens?: number | null;
  durationMs?: number | null;
}

interface RunRow {
  id: number;
  pipeline: string;
  status: string;
  dryRun?: boolean;
  error?: string | null;
  started: string;
  steps?: RunStepRow[];
}

defineProps<{ title: string; runs: RunRow[] }>();

const expanded = ref<number | null>(null);

/**
 * Toggles the step details panel for a run row.
 */
function toggle(id: number): void {
  expanded.value = expanded.value === id ? null : id;
}
</script>

<template>
  <div class="page">
    <craft-empty v-if="runs.length === 0" label="No runs yet." />
    <table v-else class="runs">
      <thead>
        <tr>
          <th>Pipeline</th>
          <th>Status</th>
          <th>Started</th>
        </tr>
      </thead>
      <tbody>
        <template v-for="run in runs" :key="run.id">
          <tr class="run-row" @click="toggle(run.id)">
            <td>
              {{ run.pipeline }}
              <craft-badge v-if="run.dryRun">Dry run</craft-badge>
            </td>
            <td>{{ run.status }}</td>
            <td>{{ run.started }}</td>
          </tr>
          <tr v-if="expanded === run.id && (run.error || (run.steps && run.steps.length > 0))">
            <td colspan="3" class="details">
              <p v-if="run.error" class="error">{{ run.error }}</p>
              <ol v-if="run.steps && run.steps.length > 0" class="steps">
                <li
                  v-for="(step, stepIndex) in run.steps"
                  :key="`${step.handle}-${stepIndex}`"
                  class="step"
                >
                  <div class="step-head">
                    <code>{{ step.handle }}</code>
                    <craft-badge v-if="step.status">{{ step.status }}</craft-badge>
                    <span v-if="step.durationMs !== null && step.durationMs !== undefined">
                      {{ step.durationMs }} ms
                    </span>
                    <span v-if="step.tokens !== null && step.tokens !== undefined">
                      {{ step.tokens }} tokens
                    </span>
                  </div>
                  <p v-if="step.error" class="error">{{ step.error }}</p>
                  <pre v-if="step.input" class="json">{{
                    JSON.stringify(step.input, null, 2)
                  }}</pre>
                  <pre v-if="step.output" class="json">{{
                    JSON.stringify(step.output, null, 2)
                  }}</pre>
                </li>
              </ol>
            </td>
          </tr>
        </template>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.page {
  padding: 1.5rem;
}

.runs {
  width: 100%;
  border-collapse: collapse;
}

.runs th,
.runs td {
  padding: 0.5rem 0.75rem;
  text-align: start;
  border-block-end: 1px solid var(--craft-border-color, #d8dee6);
}

.run-row {
  cursor: pointer;
}

.details {
  background: var(--c-surface-sunken, #f6f8fa);
}

.steps {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.step {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.step-head {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.error {
  margin: 0;
  color: var(--c-color-danger-on-quiet, #b42318);
}

.json {
  margin: 0;
  padding: 0.4rem;
  overflow-x: auto;
  font-size: 0.8rem;
  background: var(--c-surface-raised, #fff);
  border-radius: 4px;
}
</style>
