import { expect, test } from "@playwright/test";

/**
 * Builds the harness URL for the index page with the given props.
 */
function indexUrl(props: object): string {
  return `/?page=pipeline/Index&props=${encodeURIComponent(JSON.stringify(props))}`;
}

test("shows the empty state", async ({ page }) => {
  await page.goto(indexUrl({ title: "Pipeline", pipelines: [] }));

  await expect(page.getByRole("heading", { name: "Pipeline" })).toBeVisible();
  await expect(page.getByText("No pipelines yet.")).toBeVisible();
});

test("lists pipelines", async ({ page }) => {
  const pipelines = [
    { id: 1, name: "Alpha", enabled: true, trigger: "manual" },
    { id: 2, name: "Beta", enabled: false, trigger: "entrySaved" },
  ];

  await page.goto(indexUrl({ title: "Pipeline", pipelines }));

  await expect(page.getByRole("listitem")).toHaveText(["Alpha (manual)", "Beta (entrySaved)"]);
  await expect(page.getByText("No pipelines yet.")).toHaveCount(0);
});
