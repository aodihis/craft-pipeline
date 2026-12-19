import { mount } from "@vue/test-utils";
import type { Component } from "vue";
import { describe, expect, it } from "vitest";
import { getPage } from "../stubs/cp";
import "../../../resources/js/pipeline";

describe("pipeline entry", () => {
  it("registers the index page under the name the controller renders", () => {
    expect(getPage("pipeline/Index")).toBeDefined();
  });

  it("registers the edit, runs and settings pages", () => {
    expect(getPage("pipeline/Edit")).toBeDefined();
    expect(getPage("pipeline/Runs")).toBeDefined();
    expect(getPage("pipeline/Settings")).toBeDefined();
  });

  it("registers a component that renders the page props", () => {
    const page = getPage("pipeline/Index");

    expect(page).toBeDefined();

    const wrapper = mount(page as Component, {
      props: {
        title: "Pipelines",
        newUrl: "/admin/pipeline/new",
        pipelines: [
          { id: 1, name: "Alpha", enabled: true, trigger: "manual", url: "/admin/pipeline/1" },
        ],
      },
    });

    expect(wrapper.text()).toContain("Alpha");
  });
});
