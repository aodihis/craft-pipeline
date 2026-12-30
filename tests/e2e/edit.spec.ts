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
  userGroups: [
    { id: 1, name: "Editors", handle: "editors" },
    { id: 2, name: "Members", handle: "members" },
  ],
  userFields: [{ handle: "company", name: "Company", kind: "text", type: "Plain Text" }],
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
  await page.locator(".entry-title-input").fill("Digest for {{ entry_saved.data.entry.title }}");
  await page
    .locator(".mapping-item", {
      has: page.locator(".mapping-item-meta", { hasText: /^summary\s·/ }),
    })
    .click();
  await page.locator(".mapping-control .mapping-input").fill("Summary text");
  await page.locator(".entry-modal-apply").click();

  await expect(page.locator(".node:not(.trigger) .status").nth(1)).toHaveClass(/is-ok/);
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
      hasText: "{{ http_request.data.body.release.version }}",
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
    "{{ http_request.data.body.release.version }}",
  );
});

test("configures user trigger, Find users and Update user modals, and user dry-run input", async ({
  page,
}) => {
  let dryRunPayload: Record<string, unknown> | null = null;

  await page.route("**/admin/pipeline/5/dry-run", async (route) => {
    dryRunPayload = route.request().postDataJSON() as Record<string, unknown>;

    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        id: 50,
        status: "succeeded",
        dryRun: true,
        error: null,
        steps: [],
      }),
    });
  });

  await page.goto(
    editUrl({
      id: 5,
      dryRunUrl: "/admin/pipeline/5/dry-run",
      pipeline: {
        id: 5,
        name: "User onboarding",
        enabled: true,
        triggers: [{ id: 1, handle: "user_saved", type: "userSaved", settings: {} }],
        steps: [],
      },
    }),
  );

  await page.locator(".trigger").click();
  await page.locator('.inspector input[type="checkbox"]').nth(1).check();
  await expect(page.locator(".trigger .about")).toHaveText("Editors");

  await page.locator(".add").first().click();
  await page.locator(".menu .option", { hasText: "Find users" }).click();
  await page.locator(".configure-find-users").click();

  await page.locator(".find-users-limit-input").fill("20");
  await page.locator(".find-users-admin-select").selectOption("false");
  await page.locator(".find-users-modal .picker-list input").first().check();
  await page.locator(".find-users-modal .tab-filters").click();
  await page.locator(".find-users-modal .filter-search-input").fill("ada");
  await page.locator(".find-users-modal-apply").click();

  await expect(page.locator(".node:not(.trigger) .status").first()).toHaveClass(/is-ok/);
  await expect(page.locator(".entry-summary")).toContainText("Editors");
  await expect(page.locator(".entry-summary")).toContainText("Non-admins only");

  await page.locator(".add").nth(1).click();
  await page.locator(".menu .option", { hasText: "Update user" }).click();
  await page.locator(".configure-update-user").click();

  await page.locator(".update-user-fullname-input").fill("{{ user_saved.data.user.fullName }}");
  await page.locator(".update-user-status-select").selectOption("activate");
  await page.locator(".update-user-groups-mode").selectOption("replace");
  await page.locator(".update-user-modal .picker-list input").nth(1).check();
  await page.locator(".update-user-modal .goto-fields").click();
  await page.locator(".update-user-modal .mapping-control .mapping-input").fill("Acme Corp");
  await page.locator(".update-user-modal-apply").click();

  await expect(page.locator(".node:not(.trigger) .status").nth(1)).toHaveClass(/is-ok/);
  await expect(page.locator(".entry-summary")).toContainText("Triggering user");
  await expect(page.locator(".entry-summary")).toContainText("Members");
  await expect(page.locator(".entry-summary")).toContainText("Activate");
  await expect(page.locator(".entry-summary")).toContainText("company");

  await page.locator(".dry-run-toggle").click();
  await page.locator(".dry-run-user-id").fill("9");
  await page.locator(".run-dry-run").click();
  await expect(page.locator(".dry-run-summary")).toContainText("succeeded");
  expect(dryRunPayload).toEqual({ userId: 9 });
});

test("configures Clear cache, Run pipeline, and Delay steps and prevents Delay inside loops", async ({
  page,
}) => {
  await page.goto(
    editUrl({
      id: 10,
      pipeline: {
        id: 10,
        name: "Operations flow",
        enabled: true,
        triggers: [{ id: 1, handle: "manual", type: "manual", settings: {} }],
        steps: [],
      },
      pipelines: [
        {
          id: 10,
          uid: "uid-ops",
          name: "Operations flow",
          enabled: true,
          manualTriggers: ["manual"],
        },
        {
          id: 11,
          uid: "uid-child",
          name: "Downstream sync",
          enabled: true,
          manualTriggers: ["manual", "sync"],
        },
      ],
    }),
  );

  await page.locator(".add").first().click();
  await page.locator(".menu .option", { hasText: "Clear cache" }).click();
  await expect(page.locator(".node:not(.trigger) .status").first()).toHaveClass(/is-setup/);
  await page.locator('.clear-cache-targets input[value="template"]').check();
  await page.locator('.clear-cache-targets input[value="compiledViews"]').check();
  await expect(page.locator(".node:not(.trigger) .status").first()).toHaveClass(/is-ok/);

  await page.locator(".add").nth(1).click();
  await page.locator(".menu .option", { hasText: "Run pipeline" }).click();
  await expect(page.locator(".node:not(.trigger) .status").nth(1)).toHaveClass(/is-setup/);
  await expect(page.locator(".run-pipeline-select option")).toHaveCount(2);
  await page.locator(".run-pipeline-select").selectOption("11");
  await page.locator(".run-pipeline-trigger-select").selectOption("sync");
  await page.locator(".run-pipeline-site-select").selectOption("1");
  await expect(page.locator(".node:not(.trigger) .status").nth(1)).toHaveClass(/is-ok/);

  await page.locator(".add").nth(2).click();
  await page.locator(".menu .option", { hasText: "Delay" }).click();
  await expect(page.locator(".node:not(.trigger) .status").nth(2)).toHaveClass(/is-setup/);
  await page.locator(".delay-amount-input").evaluate((el) => {
    Object.assign(el, { value: "10" });
    el.dispatchEvent(new Event("input", { bubbles: true }));
  });
  await page.locator(".delay-unit-select").selectOption("minutes");
  await expect(page.locator(".node:not(.trigger) .status").nth(2)).toHaveClass(/is-ok/);

  await page.locator(".delay-mode-select").selectOption("until");
  await expect(page.locator(".node:not(.trigger) .status").nth(2)).toHaveClass(/is-setup/);
  await page.locator(".delay-until-input").evaluate((el) => {
    Object.assign(el, { value: "2026-12-31T09:00:00Z" });
    el.dispatchEvent(new Event("input", { bubbles: true }));
  });
  await expect(page.locator(".node:not(.trigger) .status").nth(2)).toHaveClass(/is-ok/);

  await page.locator(".add").nth(3).click();
  await page
    .locator(".menu .option", {
      has: page.locator(".option-label", { hasText: /^Loop$/ }),
    })
    .click();
  await page.locator(".add").nth(4).click();
  await expect(page.locator(".menu .option", { hasText: "Delay" })).toHaveCount(0);
  await page.locator(".add").nth(4).click();

  await page.locator(".node:not(.trigger)").nth(2).click();
  await expect(page.locator(".move craft-button").nth(1)).toHaveAttribute("disabled", /.*/);
});
