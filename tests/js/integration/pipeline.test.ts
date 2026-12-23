import { mount } from "@vue/test-utils";
import type { Component } from "vue";
import { describe, expect, it } from "vitest";
import { getPage } from "../stubs/cp";
import "../../../resources/js/pipeline";

describe("pipeline entry", () => {
  it("registers only the custom interactive pages", () => {
    expect(getPage("pipeline/Edit")).toBeDefined();
    expect(getPage("pipeline/Runs")).toBeDefined();
    expect(getPage("pipeline/Index")).toBeUndefined();
    expect(getPage("pipeline/Settings")).toBeUndefined();
  });

  it("mounts the registered Edit and Runs pages with controller props", () => {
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

    expect(edit.text()).toContain("Manual");
    expect(runs.html()).toContain("No runs yet.");
  });
});
