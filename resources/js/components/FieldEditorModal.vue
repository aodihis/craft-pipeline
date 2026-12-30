<script setup lang="ts">
import { ref, watch } from "vue";
import { formatToken } from "../editor/utils";
import type { DataGroup, EditorTarget } from "../editor/types";

const props = defineProps<{
  target: EditorTarget | null;
  value: string;
  dataGroups: DataGroup[];
  hasEarlierStepOutputs: boolean;
}>();

const emit = defineEmits<{
  close: [];
  apply: [value: string];
}>();

const draft = ref("");

watch(
  () => [props.target, props.value] as const,
  ([target, value]) => {
    if (target) {
      draft.value = value;
    }
  },
  { immediate: true },
);

/**
 * Appends a variable token to the editor modal's draft value.
 */
function insertToken(path: string): void {
  if (!props.target) {
    return;
  }

  draft.value = `${draft.value}${formatToken(path, props.target.editor === "expression")}`;
}

/**
 * Emits the updated draft value and closes the editor modal.
 */
function apply(): void {
  emit("apply", draft.value);
}
</script>

<template>
  <craft-dialog
    class="editor-modal"
    :open.prop="target !== null"
    :label="target?.label ?? ''"
    close-on-outside-click
    @craft-hide="emit('close')"
  >
    <div v-if="target" class="editor-modal-body">
      <p class="hint editor-syntax-hint">
        <template v-if="target.editor === 'expression'">
          Write a Twig expression (e.g. <code>entry_saved.data.entry.title != ''</code>) or a full
          Twig template using
          <code>&#123;% if ... %&#125;true&#123;% else %&#125;false&#123;% endif %&#125;</code>.
        </template>
        <template v-else>
          Write a Twig template using <code>&#123;&#123; ... &#125;&#125;</code> for values or
          <code>&#123;% ... %&#125;</code> for logic.
        </template>
      </p>
      <textarea v-model="draft" class="native-input editor-input" rows="8" spellcheck="false" />
      <div class="editor-data">
        <p class="group">Available data</p>
        <p class="hint editor-data-hint">Click a variable to insert it.</p>
        <div v-for="group in dataGroups" :key="group.label" class="editor-data-group">
          <p class="editor-data-label">{{ group.label }}</p>
          <div class="tokens">
            <button
              v-for="path in group.paths"
              :key="path"
              type="button"
              class="token editor-token"
              @click="insertToken(path)"
            >
              {{ formatToken(path, target.editor === "expression") }}
            </button>
          </div>
          <p v-if="group.hint" class="hint editor-data-hint">{{ group.hint }}</p>
        </div>
        <p v-if="!hasEarlierStepOutputs" class="hint editor-data-hint">
          Add steps above this one to use their outputs via
          <code>&lt;handle&gt;.data.&lt;key&gt;</code>.
        </p>
      </div>
    </div>
    <div slot="footer" class="modal-footer">
      <craft-button type="button" class="editor-cancel" @click="emit('close')">
        Cancel
      </craft-button>
      <craft-button type="button" variant="primary" class="editor-apply" @click="apply">
        Done
      </craft-button>
    </div>
  </craft-dialog>
</template>

<style scoped>
.editor-modal {
  --c-dialog-inline-size: min(92vw, 48rem);
  --c-dialog-max-inline-size: min(92vw, 48rem);
}

.editor-modal-body {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.native-input {
  padding: 0.4rem 0.5rem;
  background-color: var(--c-surface-raised);
  border: 1px solid var(--c-color-neutral-border-normal);
  border-radius: 6px;
}

.editor-input {
  width: 100%;
  box-sizing: border-box;
  font-family: ui-monospace, monospace;
  font-size: 0.875rem;
  line-height: 1.5;
  resize: vertical;
}

.hint {
  color: var(--c-text-quiet);
}

.editor-syntax-hint,
.editor-data-hint {
  margin: 0;
  font-size: 0.8rem;
}

.editor-data {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  padding-block-start: 0.5rem;
  border-top: 1px solid var(--c-color-border-quiet);
}

.group {
  margin: 0;
  font-size: 0.7rem;
  font-weight: 600;
  color: var(--c-text-quiet);
  text-transform: uppercase;
}

.editor-data-group {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.editor-data-label {
  margin: 0;
  font-size: 0.8rem;
  font-weight: 600;
}

.tokens {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
}

.token {
  padding: 0.2rem 0.45rem;
  font-family: ui-monospace, monospace;
  font-size: 0.75rem;
  background: var(--c-surface-sunken);
  border: 0;
  border-radius: 6px;
  cursor: pointer;
}

.modal-footer {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
}
</style>
