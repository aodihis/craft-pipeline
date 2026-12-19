import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import Settings from "../../../resources/js/pages/Settings.vue";

describe("Settings page", () => {
  it("shows a field for each loop-safety and retention setting", () => {
    const wrapper = mount(Settings, { props: { title: "Settings" } });

    expect(wrapper.findAll("craft-field").map((field) => field.attributes("label"))).toEqual([
      "Maximum chain depth",
      "Runs per pipeline per hour",
      "Agent tokens per pipeline per day",
      "Keep runs for (days)",
    ]);
  });

  it("keeps the values typed into the fields", async () => {
    const wrapper = mount(Settings, { props: { title: "Settings" } });
    const inputs = wrapper.findAll("craft-input");

    for (const input of inputs) {
      Object.assign(input.element, { value: "7" });
      await input.trigger("input");
    }

    expect(inputs.map((input) => (input.element as HTMLInputElement).value)).toEqual([
      "7",
      "7",
      "7",
      "7",
    ]);
  });
});
