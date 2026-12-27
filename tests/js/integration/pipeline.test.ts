import { describe, expect, it } from "vitest";
import Edit from "../../../resources/js/pages/Edit.vue";
import { getPage } from "../stubs/cp";
import "../../../resources/js/pipeline";

describe("pipeline entry", () => {
  it("registers the pipeline/Edit Inertia page and run poller element", () => {
    expect(getPage("pipeline/Edit")).toBe(Edit);
    expect(customElements.get("pipe-run-poller")).toBeDefined();
  });
});
