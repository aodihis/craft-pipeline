<script setup lang="ts">
interface PipelineRow {
  id: number;
  name: string;
  enabled: boolean;
  trigger: string;
}

defineProps<{ title: string; pipelines: PipelineRow[] }>();
</script>

<template>
  <h1>{{ title }}</h1>
  <p v-if="pipelines.length === 0">No pipelines yet.</p>
  <ul v-else>
    <li v-for="pipeline in pipelines" :key="pipeline.id">
      {{ pipeline.name }} ({{ pipeline.trigger }})
    </li>
  </ul>
</template>
