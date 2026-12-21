import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import Runs from "../../../resources/js/pages/Runs.vue";

describe("Runs page", () => {
  it("shows an empty state when there are no runs", () => {
    const wrapper = mount(Runs, { props: { title: "Runs", runs: [] } });

    expect(wrapper.get("craft-empty").attributes("label")).toBe("No runs yet.");
    expect(wrapper.find("table").exists()).toBe(false);
  });

  it("lists each run and expands step details on click", async () => {
    const runs = [
      {
        id: 1,
        pipeline: "Alpha",
        status: "failed",
        dryRun: true,
        error: "Boom",
        started: "2026-12-19 10:00",
        steps: [
          {
            handle: "check",
            status: "failed",
            input: { expression: "" },
            output: null,
            error: "Boom",
            tokens: 5,
            durationMs: 3,
          },
        ],
      },
    ];

    const wrapper = mount(Runs, { props: { title: "Runs", runs } });

    expect(wrapper.findAll("tbody td").map((cell) => cell.text())).toEqual([
      "Alpha Dry run",
      "failed",
      "2026-12-19 10:00",
    ]);
    expect(wrapper.find(".details").exists()).toBe(false);

    await wrapper.get(".run-row").trigger("click");
    expect(wrapper.get(".details").text()).toContain("check");
    expect(wrapper.get(".details").text()).toContain("3 ms");
    expect(wrapper.get(".details").text()).toContain("5 tokens");

    await wrapper.get(".run-row").trigger("click");
    expect(wrapper.find(".details").exists()).toBe(false);
  });
});
