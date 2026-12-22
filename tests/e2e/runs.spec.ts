import { expect, test } from "@playwright/test";

/**
 * Builds the harness URL for the runs page with the given props.
 */
function runsUrl(props: object): string {
  return `/?page=pipeline/Runs&props=${encodeURIComponent(JSON.stringify(props))}`;
}

test("shows the empty state when there are no runs", async ({ page }) => {
  await page.goto(runsUrl({ title: "Runs", runs: [] }));

  await expect(page.locator("craft-empty[label='No runs yet.']")).toHaveCount(1);
});

test("lists runs and expands step output details on click", async ({ page }) => {
  const runs = [
    {
      id: 42,
      pipeline: "Release announcement",
      status: "succeeded",
      dryRun: true,
      started: "2026-12-22 10:00",
      error: null,
      steps: [
        {
          handle: "draft_copy",
          status: "succeeded",
          durationMs: 120,
          tokens: 15,
          input: { prompt: "Announce 2.4.0" },
          output: { headline: "Release 2.4.0 is live" },
          error: null,
        },
      ],
    },
  ];

  await page.goto(runsUrl({ title: "Runs", runs }));

  await expect(page.locator(".run-row")).toContainText("Release announcement");
  await expect(page.locator(".run-row")).toContainText("Dry run");

  await page.locator(".run-row").click();

  await expect(page.locator(".details")).toContainText("draft_copy");
  await expect(page.locator(".details")).toContainText("Release 2.4.0 is live");
});
