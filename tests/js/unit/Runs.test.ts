import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import Runs from "../../../resources/js/pages/Runs.vue";

describe("Runs page", () => {
  it("shows an empty state when there are no runs", () => {
    const wrapper = mount(Runs, { props: { title: "Runs", runs: [] } });

    expect(wrapper.get("craft-empty").attributes("label")).toBe("No runs yet.");
    expect(wrapper.find("table").exists()).toBe(false);
  });

  it("lists each run", () => {
    const runs = [{ id: 1, pipeline: "Alpha", status: "failed", started: "2026-12-19 10:00" }];

    const wrapper = mount(Runs, { props: { title: "Runs", runs } });

    expect(wrapper.findAll("tbody td").map((cell) => cell.text())).toEqual([
      "Alpha",
      "failed",
      "2026-12-19 10:00",
    ]);
  });
});
