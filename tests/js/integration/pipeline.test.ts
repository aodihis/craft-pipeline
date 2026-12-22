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

  it("mounts the registered Edit, Runs, and Settings pages with controller props", () => {
    const edit = mount(getPage("pipeline/Edit") as Component, {
      props: {
        title: null,
        id: null,
        indexUrl: "/admin/pipeline",
        saveUrl: "/admin/pipeline",
        deleteUrl: null,
        dryRunUrl: null,
        testHttpUrl: "/admin/pipeline/test-http",
        pipeline: null,
        sections: [{ id: 1, name: "Blog", handle: "blog", entryTypeIds: [10] }],
        entryTypes: [{ id: 10, name: "Post", handle: "post", hasTitleField: true, fields: [] }],
        sites: [{ id: 1, name: "Default", handle: "default" }],
        authors: [{ id: 5, name: "Ada", handle: "ada" }],
        envVars: [],
        ai: { defaultProvider: null, defaultModel: null, providers: [] },
      },
    });

    const runs = mount(getPage("pipeline/Runs") as Component, {
      props: {
        title: "Runs",
        runs: [],
      },
    });

    const settings = mount(getPage("pipeline/Settings") as Component, {
      props: {
        title: "Settings",
      },
    });

    expect(edit.text()).toContain("Manual");
    expect(runs.html()).toContain("No runs yet.");
    expect(settings.html()).toContain("Save");
  });
});
