<script setup lang="ts">
interface RunRow {
  id: number;
  pipeline: string;
  status: string;
  started: string;
}

defineProps<{ title: string; runs: RunRow[] }>();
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
        <tr v-for="run in runs" :key="run.id">
          <td>{{ run.pipeline }}</td>
          <td>{{ run.status }}</td>
          <td>{{ run.started }}</td>
        </tr>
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
</style>
