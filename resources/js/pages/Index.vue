<script setup lang="ts">
interface PipelineRow {
  id: number;
  name: string;
  enabled: boolean;
  paused?: boolean;
  pausedReason?: string | null;
  lastRunStatus?: string | null;
  trigger: string;
  url: string;
}

defineProps<{ title: string; newUrl: string; pipelines: PipelineRow[] }>();
</script>

<template>
  <div class="page">
    <div class="toolbar">
      <craft-button :href="newUrl" variant="primary" icon="plus">New pipeline</craft-button>
    </div>
    <craft-empty v-if="pipelines.length === 0" label="No pipelines yet." />
    <ul v-else class="rows">
      <li v-for="pipeline in pipelines" :key="pipeline.id">
        <a :href="pipeline.url">{{ pipeline.name }}</a>
        <craft-chip>{{ pipeline.trigger }}</craft-chip>
        <craft-badge v-if="pipeline.lastRunStatus">{{ pipeline.lastRunStatus }}</craft-badge>
        <craft-badge v-if="pipeline.paused" :title="pipeline.pausedReason ?? undefined">
          Paused
        </craft-badge>
        <craft-badge v-if="!pipeline.enabled">Disabled</craft-badge>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.page {
  padding: 1.5rem;
}

.toolbar {
  display: flex;
  justify-content: flex-end;
  margin-block-end: 1rem;
}

.rows {
  list-style: none;
  margin: 0;
  padding: 0;
}

.rows li {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.75rem 0;
  border-block-start: 1px solid var(--craft-border-color, #d8dee6);
}

.rows a {
  flex: 1;
  font-weight: 600;
}
</style>
