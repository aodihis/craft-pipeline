<script setup lang="ts">
import { computed, ref } from "vue";
import type { EnvVarOption } from "../editor/types";

const props = defineProps<{
  envVars: EnvVarOption[];
}>();

const emit = defineEmits<{
  pick: [name: string];
  close: [];
}>();

const search = ref("");

const filteredEnvVars = computed(() => {
  const query = search.value.trim().toLowerCase();

  return query === ""
    ? props.envVars
    : props.envVars.filter(
        (env) => env.name.toLowerCase().includes(query) || env.hint.toLowerCase().includes(query),
      );
});
</script>

<template>
  <div class="env-panel" @keydown.esc.stop="emit('close')">
    <input
      v-model="search"
      class="native-input full-input env-search"
      type="search"
      placeholder="Filter .env variables"
      aria-label="Filter environment variables"
    />
    <div class="env-options">
      <button
        v-for="env in filteredEnvVars"
        :key="env.name"
        type="button"
        class="env-option"
        @click="emit('pick', env.name)"
      >
        <span class="env-name">{{ env.name }}</span>
        <span v-if="env.hint" class="env-hint">{{ env.hint }}</span>
      </button>
      <p v-if="filteredEnvVars.length === 0" class="hint small-hint">No matches.</p>
    </div>
  </div>
</template>

<style scoped>
.env-panel {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
  padding: 0.6rem;
  background: var(--c-surface-sunken);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: 6px;
}

.env-options {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  max-height: 9rem;
  overflow-y: auto;
}

.env-option {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.35rem 0.5rem;
  font-size: 0.85rem;
  text-align: start;
  background: none;
  border: 0;
  border-radius: 4px;
  cursor: pointer;
}

.env-option:hover {
  background: var(--c-surface-raised);
}

.env-name {
  font-family: ui-monospace, monospace;
  font-weight: 600;
}

.env-hint {
  font-size: 0.75rem;
  color: var(--c-text-quiet);
  font-family: ui-monospace, monospace;
}

.full-input {
  width: 100%;
  box-sizing: border-box;
}

.native-input {
  padding: 0.4rem 0.5rem;
  background-color: var(--c-surface-raised);
  border: 1px solid var(--c-color-neutral-border-normal);
  border-radius: 6px;
}

.hint {
  color: var(--c-text-quiet);
}

.small-hint {
  margin: 0;
  font-size: 0.8rem;
}
</style>
