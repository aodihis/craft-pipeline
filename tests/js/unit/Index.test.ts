import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import Index from "../../../resources/js/pages/Index.vue";

const base = { title: "Pipelines", newUrl: "/admin/pipeline/new" };

describe("Index page", () => {
  it("links to create a pipeline", () => {
    const wrapper = mount(Index, { props: { ...base, pipelines: [] } });

    expect(wrapper.get("craft-button").attributes("href")).toBe("/admin/pipeline/new");
  });

  it("shows an empty state when there are no pipelines", () => {
    const wrapper = mount(Index, { props: { ...base, pipelines: [] } });

    expect(wrapper.get("craft-empty").attributes("label")).toBe("No pipelines yet.");
    expect(wrapper.find("ul").exists()).toBe(false);
  });

  it("lists each pipeline with its edit link, last run, paused and disabled badges", () => {
    const pipelines = [
      {
        id: 1,
        name: "Alpha",
        enabled: true,
        paused: true,
        pausedReason: "Cap reached",
        lastRunStatus: "succeeded",
        trigger: "manual",
        url: "/admin/pipeline/1",
      },
      { id: 2, name: "Beta", enabled: false, trigger: "entrySaved", url: "/admin/pipeline/2" },
    ];

    const wrapper = mount(Index, { props: { ...base, pipelines } });

    expect(wrapper.findAll("li a").map((link) => link.attributes("href"))).toEqual([
      "/admin/pipeline/1",
      "/admin/pipeline/2",
    ]);
    expect(wrapper.findAll("craft-badge").map((badge) => badge.text())).toEqual([
      "succeeded",
      "Paused",
      "Disabled",
    ]);
    expect(wrapper.find("craft-empty").exists()).toBe(false);
  });
});
