import { mount } from "@vue/test-utils";
import type { Component } from "vue";
import { describe, expect, it } from "vitest";
import { getPage } from "../stubs/cp";
import "../../../resources/js/pipeline";

describe("pipeline entry", () => {
  it("registers the index page under the name the controller renders", () => {
    expect(getPage("pipeline/Index")).toBeDefined();
  });

  it("registers a component that renders the page props", () => {
    const page = getPage("pipeline/Index");

    expect(page).toBeDefined();

    const wrapper = mount(page as Component, {
      props: {
        title: "Pipeline",
        pipelines: [{ id: 1, name: "Alpha", enabled: true, trigger: "manual" }],
      },
    });

    expect(wrapper.text()).toContain("Alpha (manual)");
  });
});
