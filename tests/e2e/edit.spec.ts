import { expect, test } from "@playwright/test";

const baseEditProps = {
  title: null,
  id: null,
  indexUrl: "/admin/pipeline",
  saveUrl: "/admin/pipeline",
  deleteUrl: null,
  dryRunUrl: null,
  testHttpUrl: "/admin/pipeline/test-http",
  pipeline: null,
  sections: [
    { id: 1, name: "Blog", handle: "blog", entryTypeIds: [10] },
    { id: 2, name: "News", handle: "news", entryTypeIds: [11] },
  ],
  entryTypes: [
    {
      id: 10,
      name: "Article",
      handle: "article",
      hasTitleField: true,
      fields: [{ handle: "summary", name: "Summary", kind: "text", required: false }],
    },
    {
      id: 11,
      name: "Brief",
      handle: "brief",
      hasTitleField: true,
      fields: [],
    },
  ],
  sites: [{ id: 1, name: "Default", handle: "default" }],
  authors: [{ id: 5, name: "Ada Lovelace", handle: "ada" }],
  envVars: [{ name: "$API_TOKEN", hint: "•••7890" }],
  ai: {
    defaultProvider: "openai",
    defaultModel: "gpt-5.4-mini",
    providers: [
      {
        handle: "openai",
        driver: "openai",
        missingKey: false,
        models: [
          { value: "gpt-5.4-mini", hint: "Default, Cheapest" },
          { value: "gpt-5.4", hint: "Smartest" },
        ],
      },
    ],
  },
};

/**
 * Builds the harness URL for the editor page with the given props.
 */
function editUrl(overrides: Record<string, unknown> = {}): string {
  const props = { ...baseEditProps, ...overrides };

  return `/?page=pipeline/Edit&props=${encodeURIComponent(JSON.stringify(props))}`;
}

test("configures an entry trigger, Find entries modal, and authorless Create entry step", async ({
  page,
}) => {
  await page.goto(editUrl());

  await page.locator(".trigger").click();
  await page.locator("select.native").selectOption("entrySaved");
  await page.locator(".choose-sections").click();
  await page.locator('.modal-list input[type="checkbox"]').first().check();
  await page.locator(".modal-apply").click();

  await page.locator(".add").first().click();
  await page.locator(".menu .option", { hasText: "Find entries" }).click();
  await page.locator(".configure-find-entries").click();

  await page.locator(".find-entries-modal .picker-list").first().locator("input").first().check();
  await page.locator(".find-limit-input").fill("5");
  await page.locator(".find-entries-modal .tab-filters").click();
  await page.locator(".mode-twig").click();
  await page.locator(".twig-criteria-input").fill("{ title: 'Featured' }");
  await page.locator(".find-modal-apply").click();

  await expect(page.locator(".node:not(.trigger) .status").first()).toHaveClass(/is-ok/);

  await page.locator(".add").nth(1).click();
  await page.locator(".menu .option", { hasText: "Create entry" }).click();
  await page.locator(".configure-entry-step").click();

  await page.locator('.entry-step-modal input[name="entry-step-section"]').first().check();
  await page.locator('.entry-step-modal input[name="entry-step-type"]').first().check();
  await expect(page.locator(".author-trigger")).toHaveText("None");

  await page.locator(".goto-fields").click();
  await page.locator(".entry-title-input").fill("Digest for {{ entry.title }}");
  await page.locator('[data-map-field="summary"]').click();
  await page.locator(".mapping-control .mapping-input").fill("Summary text");
  await page.locator(".entry-modal-apply").click();

  await expect(page.locator(".entry-summary")).toContainText("Blog → Article");
  await expect(page.locator(".entry-summary")).toContainText("None");
  await expect(page.locator(".entry-summary")).toContainText("summary");
});

test("configures AI text and HTTP request modals with live test-request schema inference", async ({
  page,
}) => {
  await page.route("**/admin/pipeline/test-http", async (route) => {
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        ok: true,
        status: 200,
        body: { release: { version: "2.4.0" } },
        schema: {
          type: "object",
          properties: {
            release: {
              type: "object",
              properties: {
                version: { type: "string" },
              },
            },
          },
        },
      }),
    });
  });

  await page.goto(editUrl());

  await page.locator(".add").first().click();
  await page.locator(".menu .option", { hasText: "HTTP request" }).click();
  await page.locator(".configure-http-step").click();

  await page.locator(".http-method-select").selectOption("POST");
  await page.locator(".http-url-input").fill("https://api.example.test/releases");

  const httpTabs = page.locator(".http-request-modal .modal-tab");
  await httpTabs.nth(1).click();
  await page.locator(".http-auth-type").selectOption("bearer");
  await page.locator(".auth-env-btn").click();
  await page.locator(".env-option").first().click();

  await httpTabs.nth(2).click();
  await page.locator(".send-test-btn").click();
  await expect(page.locator(".test-output")).toContainText("HTTP 200");
  await page.locator(".http-modal-apply").click();

  await expect(page.locator(".entry-summary")).toContainText("POST");
  await expect(page.locator(".entry-summary")).toContainText("Bearer token");

  await page.locator(".add").nth(1).click();
  await page.locator(".menu .option", { hasText: "AI text" }).click();
  await page.locator(".configure-agent-step").click();

  await page.locator(".agent-prompt-input").fill("Summarize ");
  await page
    .locator(".agent-step-modal .agent-data-token", {
      hasText: "{{ steps.http_request.body.release.version }}",
    })
    .click();

  const agentTabs = page.locator(".agent-step-modal .modal-tab");
  await agentTabs.nth(1).click();
  await page.locator(".agent-provider-select").selectOption("openai");
  await page.locator(".agent-model-input").fill("gpt-5.4");

  await agentTabs.nth(2).click();
  await page.locator(".format-json-btn").click();
  await page
    .locator(".agent-schema-input")
    .fill(JSON.stringify({ type: "object", properties: { headline: { type: "string" } } }));
  await page.locator(".agent-modal-apply").click();

  await expect(page.locator(".entry-summary")).toContainText("openai");
  await expect(page.locator(".entry-summary")).toContainText("gpt-5.4");
  await expect(page.locator(".entry-summary")).toContainText("JSON (1 field)");
  await expect(page.locator(".entry-summary")).toContainText(
    "{{ steps.http_request.body.release.version }}",
  );
});

test("runs a dry run on an existing pipeline and displays step results", async ({ page }) => {
  await page.route("**/admin/pipeline/7/dry-run", async (route) => {
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        status: "succeeded",
        steps: [
          {
            handle: "send_email",
            status: "succeeded",
            durationMs: 4,
            output: { dryRun: true, to: ["a@example.com"], cc: ["b@example.com"], sent: false },
          },
        ],
      }),
    });
  });

  await page.goto(
    editUrl({
      id: 7,
      saveUrl: "/admin/pipeline/7",
      deleteUrl: "/admin/pipeline/7",
      dryRunUrl: "/admin/pipeline/7/dry-run",
      pipeline: {
        id: 7,
        name: "Notify team",
        enabled: true,
        pausedAt: null,
        pausedReason: null,
        triggers: [{ id: 1, type: "manual", settings: {} }],
        steps: [
          {
            handle: "send_email",
            type: "sendEmail",
            settings: {
              to: "a@example.com",
              cc: "b@example.com",
              subject: "Hello",
              body: "World",
            },
          },
        ],
      },
    }),
  );

  await page.locator(".dry-run-toggle").click();
  await page.locator(".run-dry-run").click();

  await expect(page.locator(".dry-run-summary")).toContainText("succeeded");
  await expect(page.locator(".dry-run-result")).toContainText("send_email");
});
