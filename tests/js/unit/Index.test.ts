import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import Index from "../../../resources/js/pages/Index.vue";

describe("Index page", () => {
  it("shows the title", () => {
    const wrapper = mount(Index, { props: { title: "Pipeline", pipelines: [] } });

    expect(wrapper.get("h1").text()).toBe("Pipeline");
  });

  it("shows an empty message when there are no pipelines", () => {
    const wrapper = mount(Index, { props: { title: "Pipeline", pipelines: [] } });

    expect(wrapper.text()).toContain("No pipelines yet.");
    expect(wrapper.find("ul").exists()).toBe(false);
  });

  it("lists each pipeline with its trigger", () => {
    const pipelines = [
      { id: 1, name: "Alpha", enabled: true, trigger: "manual" },
      { id: 2, name: "Beta", enabled: false, trigger: "entrySaved" },
    ];

    const wrapper = mount(Index, { props: { title: "Pipeline", pipelines } });

    const items = wrapper.findAll("li").map((item) => item.text());

    expect(items).toEqual(["Alpha (manual)", "Beta (entrySaved)"]);
    expect(wrapper.text()).not.toContain("No pipelines yet.");
  });
});
