<script setup lang="ts">
import { computed, reactive, ref } from "vue";

interface Step {
  id: string;
  type: string;
  handle: string;
}

defineProps<{ title: string; id: number | null; indexUrl: string }>();

const triggers = [
  { value: "entryCreated", label: "Entry created" },
  { value: "entrySaved", label: "Entry saved" },
  { value: "entryRemoved", label: "Entry removed" },
  { value: "schedule", label: "Schedule" },
  { value: "manual", label: "Manual" },
];

const stepTypes = [
  "Condition",
  "Find entries",
  "Create entry",
  "Update entry",
  "Agent",
  "Transform",
  "HTTP request",
  "Send email",
];

const pipeline = reactive({
  name: "",
  enabled: true,
  trigger: "manual",
  steps: [] as Step[],
});

const selected = ref<string | null>(null);
const adding = ref<number | null>(null);
const dragging = ref<number | null>(null);
const dropSlot = ref<number | null>(null);

const triggerLabel = computed(
  () => triggers.find((trigger) => trigger.value === pipeline.trigger)?.label,
);

const slots = computed(() =>
  Array.from({ length: pipeline.steps.length + 1 }, (_, index) => index),
);

const selectedStep = computed(() => pipeline.steps.find((step) => step.id === selected.value));

/**
 * Builds a handle from the step type that no other step uses yet.
 */
function newHandle(type: string): string {
  const base = type.toLowerCase().replaceAll(" ", "_");
  const used = new Set(pipeline.steps.map((step) => step.handle));
  let number = 1;

  while (used.has(`${base}_${number}`)) {
    number++;
  }

  return `${base}_${number}`;
}

/**
 * Inserts a new step of the given type at a position and selects it.
 */
function addStep(type: string, position: number): void {
  const step = { id: crypto.randomUUID(), type, handle: newHandle(type) };

  pipeline.steps.splice(position, 0, step);
  selected.value = step.id;
  adding.value = null;
}

/**
 * Removes a step and clears the selection.
 */
function removeStep(id: string): void {
  pipeline.steps.splice(
    pipeline.steps.findIndex((step) => step.id === id),
    1,
  );
  selected.value = null;
}

/**
 * Moves the dragged step to a connector slot.
 */
function dropAt(slot: number): void {
  if (dragging.value !== null) {
    const from = dragging.value;
    const [step] = pipeline.steps.splice(from, 1);

    pipeline.steps.splice(from < slot ? slot - 1 : slot, 0, step);
  }

  endDrag();
}

/**
 * Clears the drag state.
 */
function endDrag(): void {
  dragging.value = null;
  dropSlot.value = null;
}
</script>

<template>
  <div class="page">
    <div class="bar">
      <craft-input v-model="pipeline.name" class="name" placeholder="Pipeline name" />
      <label class="enabled">
        <craft-switch
          :checked="pipeline.enabled"
          @change="pipeline.enabled = $event.target.checked"
        />
        Enabled
      </label>
      <craft-button :href="indexUrl">Cancel</craft-button>
      <craft-button type="button" variant="primary" disabled>Save</craft-button>
    </div>
    <div class="body">
      <div class="canvas" @click.self="selected = null">
        <button
          type="button"
          class="node trigger"
          :class="{ active: selected === 'trigger' }"
          @click="selected = 'trigger'"
        >
          <span class="kind">Trigger</span>
          <span class="label">{{ triggerLabel }}</span>
        </button>
        <template v-for="index in slots" :key="pipeline.steps[index]?.id ?? 'end'">
          <div
            class="connector"
            :class="{ drop: dropSlot === index }"
            @dragover.prevent="dropSlot = index"
            @dragleave="dropSlot = null"
            @drop.prevent="dropAt(index)"
          >
            <span class="line" />
            <button
              type="button"
              class="add"
              aria-label="Add step"
              @click="adding = adding === index ? null : index"
            >
              +
            </button>
            <span class="line" />
            <ul v-if="adding === index" class="menu">
              <li v-for="type in stepTypes" :key="type">
                <button type="button" @click="addStep(type, index)">{{ type }}</button>
              </li>
            </ul>
          </div>
          <button
            v-if="index < pipeline.steps.length"
            type="button"
            class="node"
            draggable="true"
            :class="{
              active: selected === pipeline.steps[index].id,
              dragging: dragging === index,
            }"
            @click="selected = pipeline.steps[index].id"
            @dragstart="dragging = index"
            @dragend="endDrag"
          >
            <span class="kind">{{ pipeline.steps[index].handle }}</span>
            <span class="label">{{ pipeline.steps[index].type }}</span>
          </button>
        </template>
      </div>
      <aside class="inspector">
        <template v-if="selected === 'trigger'">
          <h2>Trigger</h2>
          <craft-field label="Runs when">
            <select slot="input" v-model="pipeline.trigger" class="native">
              <option v-for="trigger in triggers" :key="trigger.value" :value="trigger.value">
                {{ trigger.label }}
              </option>
            </select>
          </craft-field>
        </template>
        <template v-else-if="selectedStep">
          <h2>{{ selectedStep.type }}</h2>
          <craft-field
            label="Handle"
            help-text="Later steps read this step's output by its handle."
          >
            <craft-input slot="input" v-model="selectedStep.handle" />
          </craft-field>
          <craft-button type="button" variant="danger" @click="removeStep(selectedStep.id)">
            Remove step
          </craft-button>
        </template>
        <p v-else class="hint">Select a node to edit it, or press + to add a step.</p>
      </aside>
    </div>
  </div>
</template>

<style scoped>
.page {
  padding: 1.5rem;
}

.bar {
  display: flex;
  align-items: center;
  gap: 1rem;
  padding-block-end: 1rem;
}

.name {
  flex: 1;
}

.enabled {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.body {
  display: grid;
  grid-template-columns: 1fr 20rem;
  gap: 1rem;
  min-height: 28rem;
}

.canvas {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 2rem 1rem;
  border: 1px solid var(--craft-border-color, #d8dee6);
  border-radius: 8px;
  background-image: radial-gradient(#c9d1db 1px, transparent 1px);
  background-size: 18px 18px;
}

.node {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  width: 16rem;
  padding: 0.75rem 1rem;
  text-align: start;
  background: #fff;
  border: 1px solid var(--craft-border-color, #d8dee6);
  border-inline-start: 4px solid #5b6b7f;
  border-radius: 8px;
  cursor: grab;
}

.node.trigger {
  border-inline-start-color: #e5422b;
  cursor: pointer;
}

.node.active {
  outline: 2px solid #3b82f6;
}

.node.dragging {
  opacity: 0.4;
}

.kind {
  font-size: 0.75rem;
  color: #6b7785;
}

.label {
  font-weight: 600;
}

.connector {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  width: 16rem;
}

.connector.drop {
  background: rgb(59 130 246 / 15%);
  border-radius: 6px;
}

.line {
  width: 2px;
  height: 0.9rem;
  background: #98a4b3;
}

.add {
  width: 1.5rem;
  height: 1.5rem;
  line-height: 1;
  color: #5b6b7f;
  background: #fff;
  border: 1px solid #98a4b3;
  border-radius: 50%;
  cursor: pointer;
}

.menu {
  position: absolute;
  top: 1.5rem;
  z-index: 1;
  min-width: 11rem;
  margin: 0;
  padding: 0.25rem;
  list-style: none;
  background: #fff;
  border: 1px solid var(--craft-border-color, #d8dee6);
  border-radius: 6px;
  box-shadow: 0 4px 12px rgb(0 0 0 / 12%);
}

.menu button {
  width: 100%;
  padding: 0.4rem 0.6rem;
  text-align: start;
  background: none;
  border: 0;
  cursor: pointer;
}

.menu button:hover {
  background: #eef2f7;
}

.inspector {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  padding: 1rem;
  border: 1px solid var(--craft-border-color, #d8dee6);
  border-radius: 8px;
}

.inspector h2 {
  margin: 0;
  font-size: 1rem;
}

.hint {
  color: #6b7785;
}

.native {
  padding: 0.4rem 0.5rem;
}
</style>
