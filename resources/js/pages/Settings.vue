<script setup lang="ts">
import { reactive } from "vue";

defineProps<{ title: string }>();

const settings = reactive({ maxDepth: 3, runsPerHour: 60, tokensPerDay: 100000, pruneDays: 30 });
</script>

<template>
  <div class="page">
    <form class="stack">
      <craft-field label="Maximum chain depth" help-text="Stops a pipeline that triggers itself.">
        <craft-input slot="input" type="number" min="1" v-model.number="settings.maxDepth" />
      </craft-field>
      <craft-field label="Runs per pipeline per hour">
        <craft-input slot="input" type="number" min="1" v-model.number="settings.runsPerHour" />
      </craft-field>
      <craft-field label="Agent tokens per pipeline per day">
        <craft-input slot="input" type="number" min="1" v-model.number="settings.tokensPerDay" />
      </craft-field>
      <craft-field label="Keep runs for (days)">
        <craft-input slot="input" type="number" min="1" v-model.number="settings.pruneDays" />
      </craft-field>
      <craft-button type="submit" variant="primary" disabled>Save</craft-button>
    </form>
  </div>
</template>

<style scoped>
.page {
  padding: 1.5rem;
}

.stack {
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
  max-width: 32rem;
}
</style>
