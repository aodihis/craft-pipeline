import { describe, expect, it } from "vitest";
import Edit from "../../../resources/js/pages/Edit.vue";
import { getPage } from "../stubs/cp";
import "../../../resources/js/pipeline";

describe("pipeline entry", () => {
  it("registers only the custom interactive pages", () => {
    expect(getPage("pipeline/Edit")).toBe(Edit);
    expect(getPage("pipeline/Runs")).toBeUndefined();
    expect(getPage("pipeline/Index")).toBeUndefined();
    expect(getPage("pipeline/Settings")).toBeUndefined();
  });
});
