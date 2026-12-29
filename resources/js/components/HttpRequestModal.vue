<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import type { DataGroup } from "./EntryStepModal.vue";

export interface EnvVarOption {
  name: string;
  hint: string;
}

type HttpMethod = "GET" | "POST" | "PUT" | "PATCH" | "DELETE";

type AuthType = "none" | "bearer" | "apiKey" | "basic";

interface HeaderRow {
  name: string;
  value: string;
}

interface TestResult {
  ok: boolean;
  status?: number | null;
  body?: unknown;
  schema?: Record<string, unknown> | null;
  error?: string;
  message?: string;
}

const props = defineProps<{
  open: boolean;
  handle: string;
  settings: Record<string, unknown>;
  envVars: EnvVarOption[];
  testHttpUrl: string;
  dataGroups: DataGroup[];
}>();

const emit = defineEmits<{
  close: [];
  apply: [settings: Record<string, unknown>];
}>();

const methods: HttpMethod[] = ["GET", "POST", "PUT", "PATCH", "DELETE"];

const tab = ref<"request" | "auth" | "response">("request");
const activeTextField = ref<"url" | "body" | "fileAssetId">("url");

const draftMethod = ref<HttpMethod>("GET");
const draftUrl = ref("");
const draftBody = ref("");
const draftFileAssetId = ref("");
const draftFileField = ref("");
const draftFollowRedirects = ref(false);
const draftFailOnError = ref(true);
const draftAuthType = ref<AuthType>("none");
const draftAuthToken = ref("");
const draftAuthHeader = ref("X-API-Key");
const draftAuthValue = ref("");
const draftAuthUsername = ref("");
const draftAuthPassword = ref("");
const draftHeaders = ref<HeaderRow[]>([]);
const draftSchemaJson = ref("");

const envPickerTarget = ref<string | null>(null);
const envSearch = ref("");

const sampleDataJson = ref("");
const testing = ref(false);
const testResult = ref<TestResult | null>(null);

const filteredEnvVars = computed(() => {
  const query = envSearch.value.trim().toLowerCase();

  return query === ""
    ? props.envVars
    : props.envVars.filter(
        (env) => env.name.toLowerCase().includes(query) || env.hint.toLowerCase().includes(query),
      );
});

const parsedSchema = computed<{ value: Record<string, unknown> | null; error: string | null }>(
  () => {
    const raw = draftSchemaJson.value.trim();

    if (raw === "") {
      return { value: null, error: null };
    }

    try {
      const parsed: unknown = JSON.parse(raw);

      if (!parsed || typeof parsed !== "object" || Array.isArray(parsed)) {
        return { value: null, error: "Schema must be a JSON object." };
      }

      return { value: parsed as Record<string, unknown>, error: null };
    } catch {
      return { value: null, error: "Invalid JSON syntax." };
    }
  },
);

const parsedSampleData = computed<{ value: Record<string, unknown>; error: string | null }>(() => {
  const raw = sampleDataJson.value.trim();

  if (raw === "") {
    return { value: {}, error: null };
  }

  try {
    const parsed: unknown = JSON.parse(raw);

    if (!parsed || typeof parsed !== "object" || Array.isArray(parsed)) {
      return { value: {}, error: "Sample data must be a JSON object." };
    }

    return { value: parsed as Record<string, unknown>, error: null };
  } catch {
    return { value: {}, error: "Invalid sample data JSON." };
  }
});

const canApply = computed(() => parsedSchema.value.error === null);

const activeTextFieldLabel = computed(() => {
  if (activeTextField.value === "body") {
    return "Body";
  }

  if (activeTextField.value === "fileAssetId") {
    return "Upload file asset ID";
  }

  return "URL";
});

const canTest = computed(
  () =>
    !testing.value &&
    props.testHttpUrl !== "" &&
    draftUrl.value.trim() !== "" &&
    parsedSampleData.value.error === null,
);

const formattedTestBody = computed(() => {
  if (!testResult.value || testResult.value.body === undefined) {
    return "";
  }

  const raw =
    typeof testResult.value.body === "string"
      ? testResult.value.body
      : JSON.stringify(testResult.value.body, null, 2);

  return raw.length > 2000 ? `${raw.slice(0, 2000)}\n...` : raw;
});

/**
 * Parses saved headers from either row list or key/value object form.
 */
function parseHeaders(raw: unknown): HeaderRow[] {
  if (Array.isArray(raw)) {
    return raw
      .filter((item): item is Record<string, unknown> => Boolean(item) && typeof item === "object")
      .map((item) => ({
        name: typeof item.name === "string" ? item.name : "",
        value: typeof item.value === "string" ? item.value : "",
      }));
  }

  if (raw && typeof raw === "object") {
    return Object.entries(raw as Record<string, unknown>).map(([name, value]) => ({
      name,
      value: typeof value === "string" ? value : "",
    }));
  }

  return [];
}

/**
 * Formats a saved response schema object as pretty JSON.
 */
function formatSavedSchema(raw: unknown): string {
  if (!raw || typeof raw !== "object" || Array.isArray(raw) || Object.keys(raw).length === 0) {
    return "";
  }

  return JSON.stringify(raw, null, 2);
}

const testRequestState = {
  controller: null as AbortController | null,
  requestId: 0,
};

/**
 * Cancels any in-flight test HTTP request and clears the loading state.
 */
function abortPendingTest(): void {
  testRequestState.requestId++;
  testRequestState.controller?.abort();
  testRequestState.controller = null;
  testing.value = false;
}

onBeforeUnmount(abortPendingTest);

watch(tab, () => {
  envPickerTarget.value = null;
});

watch(
  () => props.open,
  (isOpen) => {
    abortPendingTest();

    if (!isOpen) {
      return;
    }

    tab.value = "request";
    activeTextField.value = "url";
    envPickerTarget.value = null;
    envSearch.value = "";
    sampleDataJson.value = "";
    testResult.value = null;

    const rawMethod =
      typeof props.settings.method === "string" ? props.settings.method.toUpperCase() : "GET";

    draftMethod.value = methods.includes(rawMethod as HttpMethod)
      ? (rawMethod as HttpMethod)
      : "GET";
    draftUrl.value = typeof props.settings.url === "string" ? props.settings.url : "";

    const rawBody = props.settings.body;

    if (typeof rawBody === "string") {
      draftBody.value = rawBody;
    } else if (rawBody && typeof rawBody === "object") {
      draftBody.value = JSON.stringify(rawBody, null, 2);
    } else {
      draftBody.value = "";
    }

    const auth =
      props.settings.auth &&
      typeof props.settings.auth === "object" &&
      !Array.isArray(props.settings.auth)
        ? (props.settings.auth as Record<string, unknown>)
        : {};

    const type = typeof auth.type === "string" ? auth.type : "none";

    draftAuthType.value =
      type === "bearer" || type === "apiKey" || type === "basic" ? type : "none";
    draftAuthToken.value = typeof auth.token === "string" ? auth.token : "";
    draftAuthHeader.value =
      typeof auth.header === "string" && auth.header.trim() !== "" ? auth.header : "X-API-Key";
    draftAuthValue.value = typeof auth.value === "string" ? auth.value : "";
    draftAuthUsername.value = typeof auth.username === "string" ? auth.username : "";
    draftAuthPassword.value = typeof auth.password === "string" ? auth.password : "";

    draftHeaders.value = parseHeaders(props.settings.headers);
    draftSchemaJson.value = formatSavedSchema(props.settings.responseSchema);

    const rawFileAssetId = props.settings.fileAssetId;

    draftFileAssetId.value =
      typeof rawFileAssetId === "string" || typeof rawFileAssetId === "number"
        ? String(rawFileAssetId)
        : "";
    draftFileField.value =
      typeof props.settings.fileField === "string" ? props.settings.fileField : "";
    draftFollowRedirects.value = props.settings.followRedirects === true;
    draftFailOnError.value = props.settings.failOnError !== false;
  },
  { immediate: true },
);

/**
 * Toggles the .env suggestion popover for a specific field target.
 */
function toggleEnvPicker(target: string): void {
  envPickerTarget.value = envPickerTarget.value === target ? null : target;
  envSearch.value = "";
}

/**
 * Formats an env variable token as $VAR when standalone or ${VAR} when appended.
 */
function appendEnvToken(current: string, envName: string): string {
  const bare = envName.startsWith("$") ? envName.slice(1) : envName;

  return current.trim() === "" ? `$${bare}` : `${current}\${${bare}}`;
}

/**
 * Inserts the chosen .env variable into the active target field.
 */
function pickEnvVar(envName: string): void {
  const target = envPickerTarget.value;

  if (!target) {
    return;
  }

  if (target === "url") {
    draftUrl.value = appendEnvToken(draftUrl.value, envName);
  } else if (target === "auth.token") {
    draftAuthToken.value = appendEnvToken(draftAuthToken.value, envName);
  } else if (target === "auth.value") {
    draftAuthValue.value = appendEnvToken(draftAuthValue.value, envName);
  } else if (target === "auth.username") {
    draftAuthUsername.value = appendEnvToken(draftAuthUsername.value, envName);
  } else if (target === "auth.password") {
    draftAuthPassword.value = appendEnvToken(draftAuthPassword.value, envName);
  } else if (target.startsWith("header.")) {
    const index = Number(target.slice("header.".length));

    if (draftHeaders.value[index]) {
      draftHeaders.value[index].value = appendEnvToken(draftHeaders.value[index].value, envName);
    }
  }

  envPickerTarget.value = null;
}

/**
 * Appends a Twig variable token into the active URL, Body, or File asset field.
 */
function insertDataToken(path: string): void {
  const token = `{{ ${path} }}`;

  if (activeTextField.value === "body") {
    draftBody.value = `${draftBody.value}${token}`;
  } else if (activeTextField.value === "fileAssetId") {
    draftFileAssetId.value = `${draftFileAssetId.value}${token}`;
  } else {
    draftUrl.value = `${draftUrl.value}${token}`;
  }
}

/**
 * Adds a blank header row.
 */
function addHeader(): void {
  draftHeaders.value.push({ name: "", value: "" });
}

/**
 * Removes a header row by index.
 */
function removeHeader(index: number): void {
  draftHeaders.value.splice(index, 1);

  if (envPickerTarget.value?.startsWith("header.")) {
    envPickerTarget.value = null;
  }
}

/**
 * Builds the serialized settings object from the current modal draft.
 */
function buildPayload(): Record<string, unknown> {
  const next: Record<string, unknown> = {
    method: draftMethod.value,
  };

  if (draftUrl.value.trim() !== "") {
    next.url = draftUrl.value.trim();
  }

  if (draftBody.value.trim() !== "") {
    next.body = draftBody.value;
  }

  if (draftFileAssetId.value.trim() !== "") {
    next.fileAssetId = draftFileAssetId.value.trim();

    if (draftFileField.value.trim() !== "") {
      next.fileField = draftFileField.value.trim();
    }
  }

  if (draftFollowRedirects.value) {
    next.followRedirects = true;
  }

  if (!draftFailOnError.value) {
    next.failOnError = false;
  }

  if (draftAuthType.value === "bearer" && draftAuthToken.value.trim() !== "") {
    next.auth = { type: "bearer", token: draftAuthToken.value.trim() };
  } else if (draftAuthType.value === "apiKey" && draftAuthValue.value.trim() !== "") {
    next.auth = {
      type: "apiKey",
      header: draftAuthHeader.value.trim() || "X-API-Key",
      value: draftAuthValue.value.trim(),
    };
  } else if (
    draftAuthType.value === "basic" &&
    (draftAuthUsername.value.trim() !== "" || draftAuthPassword.value.trim() !== "")
  ) {
    next.auth = {
      type: "basic",
      username: draftAuthUsername.value.trim(),
      password: draftAuthPassword.value.trim(),
    };
  }

  const headers = draftHeaders.value
    .map((row) => ({ name: row.name.trim(), value: row.value }))
    .filter((row) => row.name !== "");

  if (headers.length > 0) {
    next.headers = headers;
  }

  if (parsedSchema.value.value && Object.keys(parsedSchema.value.value).length > 0) {
    next.responseSchema = parsedSchema.value.value;
  }

  return next;
}

/**
 * Reads CSRF headers from the meta tag and Laravel's XSRF-TOKEN cookie.
 */
function csrfHeaders(): Record<string, string> {
  const headers: Record<string, string> = {};
  const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;

  if (meta) {
    headers["X-CSRF-TOKEN"] = meta;
  }

  const cookie = document.cookie
    .split("; ")
    .find((entry) => entry.startsWith("XSRF-TOKEN="))
    ?.slice("XSRF-TOKEN=".length);

  if (cookie) {
    try {
      headers["X-XSRF-TOKEN"] = decodeURIComponent(cookie);
    } catch {
      headers["X-XSRF-TOKEN"] = cookie;
    }
  }

  return headers;
}

/**
 * Sends a single test HTTP request using the current draft and optional sample data.
 */
async function sendTestRequest(): Promise<void> {
  if (!canTest.value) {
    return;
  }

  abortPendingTest();
  testRequestState.requestId++;
  const requestId = testRequestState.requestId;
  const controller = new AbortController();

  testRequestState.controller = controller;
  testing.value = true;
  testResult.value = null;

  try {
    const response = await fetch(props.testHttpUrl, {
      method: "POST",
      credentials: "same-origin",
      signal: controller.signal,
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        ...csrfHeaders(),
      },
      body: JSON.stringify({
        ...buildPayload(),
        sampleData: parsedSampleData.value.value,
      }),
    });

    const data = (await response.json().catch(() => null)) as TestResult | null;

    if (requestId !== testRequestState.requestId) {
      return;
    }

    if (!data) {
      testResult.value = {
        ok: false,
        error: `Test request failed (${response.status}).`,
      };

      return;
    }

    testResult.value = data.ok
      ? data
      : {
          ok: false,
          error: data.error ?? data.message ?? `Test request failed (${response.status}).`,
        };

    if (data.ok && data.schema && draftSchemaJson.value.trim() === "") {
      draftSchemaJson.value = JSON.stringify(data.schema, null, 2);
    }
  } catch {
    if (requestId !== testRequestState.requestId) {
      return;
    }

    testResult.value = { ok: false, error: "Could not reach the server to test this request." };
  } finally {
    if (requestId === testRequestState.requestId) {
      testRequestState.controller = null;
      testing.value = false;
    }
  }
}

/**
 * Applies the schema detected from the last test request into the schema editor.
 */
function applyDetectedSchema(): void {
  if (testResult.value?.schema) {
    draftSchemaJson.value = JSON.stringify(testResult.value.schema, null, 2);
  }
}

/**
 * Commits the modal's draft settings back to the step.
 */
function apply(): void {
  if (!canApply.value) {
    return;
  }

  emit("apply", buildPayload());
}
</script>

<template>
  <craft-dialog
    class="http-request-modal"
    :open.prop="open"
    label="Configure HTTP request"
    close-on-outside-click
    @craft-hide="emit('close')"
  >
    <div v-if="open" class="http-modal-body">
      <div class="modal-tabs" role="tablist">
        <button
          type="button"
          role="tab"
          class="modal-tab"
          :class="{ active: tab === 'request' }"
          :aria-selected="tab === 'request'"
          @click="tab = 'request'"
        >
          Request
        </button>
        <button
          type="button"
          role="tab"
          class="modal-tab"
          :class="{ active: tab === 'auth' }"
          :aria-selected="tab === 'auth'"
          @click="tab = 'auth'"
        >
          Auth &amp; Headers
        </button>
        <button
          type="button"
          role="tab"
          class="modal-tab"
          :class="{ active: tab === 'response' }"
          :aria-selected="tab === 'response'"
          @click="tab = 'response'"
        >
          Response
        </button>
      </div>

      <div v-if="tab === 'request'" class="pane">
        <div class="request-row">
          <label class="field-label method-field">
            <span>Method</span>
            <select v-model="draftMethod" class="native http-method-select">
              <option v-for="method in methods" :key="method" :value="method">
                {{ method }}
              </option>
            </select>
          </label>
          <div class="field-label url-field">
            <span>URL <span class="required">*</span></span>
            <div class="input-with-env">
              <input
                v-model="draftUrl"
                class="native-input full-input http-url-input"
                :class="{ 'is-missing': draftUrl.trim() === '' }"
                type="text"
                placeholder="https://api.example.com/items/{{ entry_saved.data.entry.id }}"
                @focus="activeTextField = 'url'"
              />
              <button
                v-if="envVars.length > 0"
                type="button"
                class="env-btn"
                title="Insert .env variable"
                @click="toggleEnvPicker('url')"
              >
                $env
              </button>
            </div>
          </div>
        </div>

        <div
          v-if="envPickerTarget === 'url'"
          class="env-panel"
          @keydown.esc.stop="envPickerTarget = null"
        >
          <input
            v-model="envSearch"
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
              @click="pickEnvVar(env.name)"
            >
              <span class="env-name">{{ env.name }}</span>
              <span v-if="env.hint" class="env-hint">{{ env.hint }}</span>
            </button>
            <p v-if="filteredEnvVars.length === 0" class="hint small-hint">No matches.</p>
          </div>
        </div>

        <label class="field-label">
          <span>Body (optional)</span>
          <textarea
            v-model="draftBody"
            class="native-input code-input http-body-input"
            rows="5"
            spellcheck="false"
            placeholder='{"title": "{{ entry_saved.data.entry.title }}"}'
            @focus="activeTextField = 'body'"
          />
        </label>

        <div class="two-col">
          <label class="field-label">
            <span>Upload file asset ID (optional)</span>
            <input
              v-model="draftFileAssetId"
              class="native-input full-input http-file-asset-input"
              type="text"
              placeholder="{{ asset_saved.data.asset.id }}"
              @focus="activeTextField = 'fileAssetId'"
            />
          </label>
          <label class="field-label">
            <span>File form field name</span>
            <input
              v-model="draftFileField"
              class="native-input full-input http-file-field-input"
              type="text"
              placeholder="file"
            />
          </label>
        </div>

        <div class="http-options-row">
          <label class="checkbox-label">
            <input v-model="draftFollowRedirects" class="http-follow-redirects" type="checkbox" />
            <span>Follow redirects (up to 5, SSRF-checked)</span>
          </label>
          <label class="checkbox-label">
            <input v-model="draftFailOnError" class="http-fail-on-error" type="checkbox" />
            <span>Fail step on 4xx/5xx error</span>
          </label>
        </div>

        <div class="mapping-data">
          <p class="group">Available data</p>
          <p class="hint small-hint">
            Click a variable to insert it into {{ activeTextFieldLabel }}.
          </p>
          <div v-for="group in dataGroups" :key="group.label" class="mapping-data-group">
            <p class="mapping-data-label">{{ group.label }}</p>
            <div class="tokens">
              <button
                v-for="path in group.paths"
                :key="path"
                type="button"
                class="token http-data-token"
                @click="insertDataToken(path)"
              >
                {{ `\{\{ ${path} \}\}` }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <div v-else-if="tab === 'auth'" class="pane">
        <p class="env-callout">
          Store API keys, tokens, and secrets in your <code>.env</code> file and reference them as
          <code>$MY_API_KEY</code> or <code>Bearer ${MY_API_KEY}</code> instead of pasting raw
          secrets here.
        </p>

        <label class="field-label">
          <span>Authentication</span>
          <select v-model="draftAuthType" class="native full-input http-auth-type">
            <option value="none">None</option>
            <option value="bearer">Bearer token</option>
            <option value="apiKey">API key header</option>
            <option value="basic">Basic auth</option>
          </select>
        </label>

        <div v-if="draftAuthType === 'bearer'" class="field-label">
          <span>Token</span>
          <div class="input-with-env">
            <input
              v-model="draftAuthToken"
              class="native-input full-input http-auth-token"
              type="text"
              autocomplete="off"
              spellcheck="false"
              placeholder="$API_TOKEN"
            />
            <button
              v-if="envVars.length > 0"
              type="button"
              class="env-btn auth-env-btn"
              title="Insert .env variable"
              @click="toggleEnvPicker('auth.token')"
            >
              $env
            </button>
          </div>
        </div>

        <div v-else-if="draftAuthType === 'apiKey'" class="two-col">
          <label class="field-label">
            <span>Header name</span>
            <input
              v-model="draftAuthHeader"
              class="native-input full-input http-auth-header"
              type="text"
              placeholder="X-API-Key"
            />
          </label>
          <div class="field-label">
            <span>API key</span>
            <div class="input-with-env">
              <input
                v-model="draftAuthValue"
                class="native-input full-input http-auth-value"
                type="text"
                autocomplete="off"
                spellcheck="false"
                placeholder="$API_KEY"
              />
              <button
                v-if="envVars.length > 0"
                type="button"
                class="env-btn auth-env-btn"
                title="Insert .env variable"
                @click="toggleEnvPicker('auth.value')"
              >
                $env
              </button>
            </div>
          </div>
        </div>

        <div v-else-if="draftAuthType === 'basic'" class="two-col">
          <div class="field-label">
            <span>Username</span>
            <div class="input-with-env">
              <input
                v-model="draftAuthUsername"
                class="native-input full-input http-auth-username"
                type="text"
                placeholder="$API_USER"
              />
              <button
                v-if="envVars.length > 0"
                type="button"
                class="env-btn"
                title="Insert .env variable"
                @click="toggleEnvPicker('auth.username')"
              >
                $env
              </button>
            </div>
          </div>
          <div class="field-label">
            <span>Password</span>
            <div class="input-with-env">
              <input
                v-model="draftAuthPassword"
                class="native-input full-input http-auth-password"
                type="text"
                autocomplete="off"
                spellcheck="false"
                placeholder="$API_PASSWORD"
              />
              <button
                v-if="envVars.length > 0"
                type="button"
                class="env-btn"
                title="Insert .env variable"
                @click="toggleEnvPicker('auth.password')"
              >
                $env
              </button>
            </div>
          </div>
        </div>

        <div
          v-if="envPickerTarget && envPickerTarget.startsWith('auth.')"
          class="env-panel"
          @keydown.esc.stop="envPickerTarget = null"
        >
          <input
            v-model="envSearch"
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
              @click="pickEnvVar(env.name)"
            >
              <span class="env-name">{{ env.name }}</span>
              <span v-if="env.hint" class="env-hint">{{ env.hint }}</span>
            </button>
            <p v-if="filteredEnvVars.length === 0" class="hint small-hint">No matches.</p>
          </div>
        </div>

        <div class="headers-section">
          <div class="section-header">
            <p class="setup-label">Headers</p>
            <craft-button type="button" class="add-header-btn" @click="addHeader">
              Add header
            </craft-button>
          </div>

          <div v-if="draftHeaders.length > 0" class="headers-list">
            <div v-for="(row, index) in draftHeaders" :key="index" class="header-item">
              <div class="header-row">
                <input
                  v-model="row.name"
                  class="native-input header-name"
                  type="text"
                  placeholder="Header name"
                  aria-label="Header name"
                />
                <div class="input-with-env header-value-wrap">
                  <input
                    v-model="row.value"
                    class="native-input full-input header-value"
                    type="text"
                    placeholder="Value or $ENV_VAR"
                    aria-label="Header value"
                  />
                  <button
                    v-if="envVars.length > 0"
                    type="button"
                    class="env-btn header-env-btn"
                    title="Insert .env variable"
                    @click="toggleEnvPicker(`header.${index}`)"
                  >
                    $env
                  </button>
                </div>
                <button type="button" class="remove-btn" @click="removeHeader(index)">
                  Remove
                </button>
              </div>
              <div
                v-if="envPickerTarget === `header.${index}`"
                class="env-panel"
                @keydown.esc.stop="envPickerTarget = null"
              >
                <input
                  v-model="envSearch"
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
                    @click="pickEnvVar(env.name)"
                  >
                    <span class="env-name">{{ env.name }}</span>
                    <span v-if="env.hint" class="env-hint">{{ env.hint }}</span>
                  </button>
                  <p v-if="filteredEnvVars.length === 0" class="hint small-hint">No matches.</p>
                </div>
              </div>
            </div>
          </div>
          <p v-else class="hint small-hint">No custom headers.</p>
        </div>
      </div>

      <div v-else class="pane">
        <div class="test-section">
          <div class="section-header">
            <p class="setup-label">Test request</p>
            <craft-button
              type="button"
              class="send-test-btn"
              :disabled="!canTest"
              @click="sendTestRequest"
            >
              {{ testing ? "Sending..." : "Send test request" }}
            </craft-button>
          </div>

          <label class="field-label">
            <span>Sample data JSON (optional, for Twig variables)</span>
            <textarea
              v-model="sampleDataJson"
              class="native-input code-input http-sample-input"
              rows="2"
              spellcheck="false"
              placeholder='{"entry": {"id": 1, "title": "Sample"}}'
            />
          </label>
          <p v-if="parsedSampleData.error" class="error-text">{{ parsedSampleData.error }}</p>

          <div v-if="testResult" class="test-output">
            <div class="test-output-head">
              <craft-badge v-if="testResult.ok">HTTP {{ testResult.status }}</craft-badge>
              <span v-else class="error-text">{{ testResult.error }}</span>
              <button
                v-if="testResult.ok && testResult.schema"
                type="button"
                class="apply-schema-btn"
                @click="applyDetectedSchema"
              >
                Use detected schema
              </button>
            </div>
            <pre v-if="testResult.ok && formattedTestBody" class="test-body">{{
              formattedTestBody
            }}</pre>
          </div>
        </div>

        <div class="schema-section">
          <p class="setup-label">Response schema (optional)</p>
          <textarea
            v-model="draftSchemaJson"
            class="native-input code-input http-schema-input"
            rows="7"
            spellcheck="false"
            placeholder='{ "type": "object", "properties": { "id": { "type": "string" } } }'
          />
          <p v-if="parsedSchema.error" class="error-text">{{ parsedSchema.error }}</p>
          <p v-else class="hint small-hint">
            Describe the expected JSON response body (or click <strong>Send test request</strong>
            to detect it automatically) so later steps can pick
            <code>{{ handle }}.data.body.&lt;field&gt;</code>.
          </p>
        </div>
      </div>
    </div>

    <div slot="footer" class="modal-footer">
      <craft-button type="button" class="http-modal-cancel" @click="emit('close')">
        Cancel
      </craft-button>
      <craft-button
        type="button"
        variant="primary"
        class="http-modal-apply"
        :disabled="!canApply"
        @click="apply"
      >
        Done
      </craft-button>
    </div>
  </craft-dialog>
</template>

<style scoped>
.http-request-modal {
  --c-dialog-inline-size: min(94vw, 56rem);
  --c-dialog-max-inline-size: min(94vw, 56rem);
}

.http-modal-body {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.modal-tabs {
  display: flex;
  gap: 0.25rem;
  border-bottom: 1px solid var(--c-color-border-quiet);
}

.modal-tab {
  padding: 0.5rem 0.9rem;
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--c-text-quiet);
  background: none;
  border: 0;
  border-bottom: 2px solid transparent;
  cursor: pointer;
}

.modal-tab.active {
  color: var(--c-text-normal);
  border-bottom-color: var(--c-color-accent-border-loud);
}

.pane {
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
  gap: 0.9rem;
  height: min(60vh, 28rem);
  overflow-y: auto;
  padding: 0.35rem 0.5rem;
}

.request-row {
  display: flex;
  gap: 0.65rem;
  align-items: flex-end;
}

.method-field {
  flex: 0 0 7rem;
}

.url-field {
  flex: 1 1 auto;
  min-width: 0;
}

.two-col {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.75rem;
}

.http-options-row {
  display: flex;
  flex-wrap: wrap;
  gap: 1rem;
}

.checkbox-label {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  font-size: 0.85rem;
  font-weight: 500;
  cursor: pointer;
}

.field-label {
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
  font-size: 0.85rem;
  font-weight: 500;
}

.setup-label {
  margin: 0;
  font-size: 0.85rem;
  font-weight: 600;
}

.required {
  color: var(--c-color-danger-text-normal);
}

.full-input {
  width: 100%;
  box-sizing: border-box;
}

.code-input {
  width: 100%;
  box-sizing: border-box;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 0.85rem;
  line-height: 1.5;
  resize: vertical;
}

.input-with-env {
  display: flex;
  gap: 0.35rem;
  align-items: center;
}

.env-btn {
  flex: 0 0 auto;
  padding: 0.4rem 0.55rem;
  font-size: 0.75rem;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  color: var(--c-text-quiet);
  background: var(--c-surface-sunken);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: 6px;
  cursor: pointer;
}

.env-btn:hover {
  color: var(--c-text-normal);
}

.env-callout {
  margin: 0;
  padding: 0.55rem 0.75rem;
  font-size: 0.8rem;
  line-height: 1.45;
  color: var(--c-text-normal);
  background: var(--c-surface-sunken);
  border-left: 3px solid var(--c-color-accent-border-loud);
  border-radius: 4px;
}

.env-panel {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  padding: 0.45rem;
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: 6px;
}

.env-options {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  max-height: 8.5rem;
  overflow-y: auto;
}

.env-option {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.35rem 0.5rem;
  font-size: 0.8rem;
  text-align: start;
  color: var(--c-text-normal);
  background: none;
  border: 0;
  border-radius: 4px;
  cursor: pointer;
}

.env-option:hover {
  background: var(--c-surface-sunken);
}

.env-name {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-weight: 600;
}

.env-hint {
  font-size: 0.75rem;
  color: var(--c-text-quiet);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 18rem;
}

.section-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}

.headers-section,
.test-section,
.schema-section {
  display: flex;
  flex-direction: column;
  gap: 0.55rem;
}

.headers-list {
  display: flex;
  flex-direction: column;
  gap: 0.45rem;
}

.header-item {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.header-row {
  display: flex;
  gap: 0.45rem;
  align-items: center;
}

.header-name {
  flex: 1 1 10rem;
  min-width: 7rem;
}

.header-value-wrap {
  flex: 2 1 14rem;
  min-width: 10rem;
}

.remove-btn,
.apply-schema-btn {
  padding: 0.3rem 0.55rem;
  font-size: 0.8rem;
  background: none;
  border: 1px solid var(--c-color-border-quiet);
  border-radius: 4px;
  cursor: pointer;
}

.remove-btn {
  color: var(--c-color-danger-text-normal);
}

.apply-schema-btn {
  color: var(--c-text-normal);
}

.test-output {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
  padding: 0.55rem;
  background: var(--c-surface-sunken);
  border-radius: 6px;
}

.test-output-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
}

.test-body {
  margin: 0;
  max-height: 8rem;
  overflow: auto;
  font-size: 0.75rem;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
}

.error-text {
  margin: 0;
  font-size: 0.8rem;
  color: var(--c-color-danger-text-normal);
}

.mapping-data {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  padding-top: 0.65rem;
  border-top: 1px solid var(--c-color-border-quiet);
}

.mapping-data-group {
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
}

.mapping-data-label {
  margin: 0;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--c-text-quiet);
}

.group {
  margin: 0;
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--c-text-quiet);
}

.tokens {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
}

.token {
  padding: 0.25rem 0.5rem;
  font-size: 0.8rem;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  color: var(--c-text-normal);
  background: var(--c-surface-sunken);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: 4px;
  cursor: pointer;
}

.hint {
  margin: 0;
  color: var(--c-text-quiet);
}

.small-hint {
  font-size: 0.8rem;
}

.native,
.native-input {
  padding: 0.45rem 0.6rem;
  font: inherit;
  font-size: 0.875rem;
  color: var(--c-text-normal);
  background: var(--c-surface-raised);
  border: 1px solid var(--c-color-border-quiet);
  border-radius: 6px;
}

.is-missing {
  border-color: var(--c-color-warning-fill-loud);
}

.modal-footer {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
}
</style>
