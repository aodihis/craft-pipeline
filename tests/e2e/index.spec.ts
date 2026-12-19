import { expect, test } from "@playwright/test";

/**
 * Builds the harness URL for the index page with the given props.
 */
function indexUrl(props: object): string {
  return `/?page=pipeline/Index&props=${encodeURIComponent(JSON.stringify(props))}`;
}

test("shows the empty state", async ({ page }) => {
  await page.goto(indexUrl({ title: "Pipelines", newUrl: "/new", pipelines: [] }));

  await expect(page.locator("craft-empty[label='No pipelines yet.']")).toHaveCount(1);
});

test("lists pipelines", async ({ page }) => {
  const pipelines = [
    { id: 1, name: "Alpha", enabled: true, trigger: "manual", url: "/1" },
    { id: 2, name: "Beta", enabled: false, trigger: "entrySaved", url: "/2" },
  ];

  await page.goto(indexUrl({ title: "Pipelines", newUrl: "/new", pipelines }));

  await expect(page.getByRole("listitem")).toHaveText([
    /Alpha\s*manual/,
    /Beta\s*entrySaved\s*Disabled/,
  ]);
  await expect(page.locator("craft-empty[label='No pipelines yet.']")).toHaveCount(0);
});
