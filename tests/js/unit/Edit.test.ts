import { mount } from "@vue/test-utils";
import type { VueWrapper } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import Edit from "../../../resources/js/pages/Edit.vue";

const props = { title: "New pipeline", id: null, indexUrl: "/admin/pipeline" };

/**
 * Adds a step of a type through the "+" at a connector slot.
 */
async function addStep(wrapper: VueWrapper, slot: number, type: string): Promise<void> {
  await wrapper.findAll(".add")[slot].trigger("click");

  const choice = wrapper.findAll(".menu button").find((button) => button.text() === type);

  await choice?.trigger("click");
}

/**
 * Returns the step node labels in order.
 */
function labels(wrapper: VueWrapper): string[] {
  return wrapper.findAll(".node:not(.trigger) .label").map((node) => node.text());
}

describe("Edit page", () => {
  it("starts with only the trigger node and a hint", () => {
    const wrapper = mount(Edit, { props });

    expect(wrapper.get(".trigger .label").text()).toBe("Manual");
    expect(labels(wrapper)).toEqual([]);
    expect(wrapper.get(".hint").text()).toContain("Select a node");
    expect(wrapper.get("craft-button[href]").attributes("href")).toBe(props.indexUrl);
  });

  it("adds steps at a connector and selects the new one", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Condition");
    await addStep(wrapper, 0, "Agent");

    expect(labels(wrapper)).toEqual(["Agent", "Condition"]);
    expect(wrapper.get(".inspector h2").text()).toBe("Agent");
    expect(wrapper.find(".menu").exists()).toBe(false);
  });

  it("closes the add menu when its button is pressed again", async () => {
    const wrapper = mount(Edit, { props });

    await wrapper.get(".add").trigger("click");
    await wrapper.get(".add").trigger("click");

    expect(wrapper.find(".menu").exists()).toBe(false);
  });

  it("gives steps of one type unique handles", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "HTTP request");
    await addStep(wrapper, 1, "HTTP request");

    expect(wrapper.findAll(".node:not(.trigger) .kind").map((node) => node.text())).toEqual([
      "http_request_1",
      "http_request_2",
    ]);
  });

  it("edits the handle of the selected step", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Agent");

    const input = wrapper.get(".inspector craft-input");

    Object.assign(input.element, { value: "summary" });
    await input.trigger("input");

    expect(wrapper.get(".node:not(.trigger) .kind").text()).toBe("summary");
  });

  it("removes the selected step", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Agent");
    await wrapper.get(".inspector craft-button").trigger("click");

    expect(labels(wrapper)).toEqual([]);
    expect(wrapper.find(".hint").exists()).toBe(true);
  });

  it("selects the trigger and changes it", async () => {
    const wrapper = mount(Edit, { props });

    await wrapper.get(".trigger").trigger("click");
    await wrapper.get("select.native").setValue("schedule");

    expect(wrapper.get(".trigger .label").text()).toBe("Schedule");
    expect(wrapper.get(".trigger").classes()).toContain("active");
  });

  it("clears the selection when the canvas is clicked", async () => {
    const wrapper = mount(Edit, { props });

    await wrapper.get(".trigger").trigger("click");
    await wrapper.get(".canvas").trigger("click");

    expect(wrapper.find(".hint").exists()).toBe(true);
  });

  it("selects a step when it is clicked", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Agent");
    await addStep(wrapper, 1, "Condition");
    await wrapper.findAll(".node:not(.trigger)")[0].trigger("click");

    expect(wrapper.get(".inspector h2").text()).toBe("Agent");
  });

  it("reorders steps by dragging a node to a connector", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Condition");
    await addStep(wrapper, 1, "Agent");
    await addStep(wrapper, 2, "Transform");

    await wrapper.findAll(".node:not(.trigger)")[0].trigger("dragstart");
    await wrapper.findAll(".connector")[3].trigger("dragover");

    expect(wrapper.findAll(".connector")[3].classes()).toContain("drop");

    await wrapper.findAll(".connector")[3].trigger("drop");

    expect(labels(wrapper)).toEqual(["Agent", "Transform", "Condition"]);
    expect(wrapper.find(".dragging").exists()).toBe(false);
    expect(wrapper.find(".connector.drop").exists()).toBe(false);

    await wrapper.findAll(".node:not(.trigger)")[2].trigger("dragstart");
    await wrapper.findAll(".connector")[0].trigger("drop");

    expect(labels(wrapper)).toEqual(["Condition", "Agent", "Transform"]);
  });

  it("ignores a drop that did not start from a node", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Condition");
    await addStep(wrapper, 1, "Agent");
    await wrapper.findAll(".connector")[0].trigger("drop");

    expect(labels(wrapper)).toEqual(["Condition", "Agent"]);
  });

  it("clears the drop highlight when the drag leaves a connector", async () => {
    const wrapper = mount(Edit, { props });

    await wrapper.get(".connector").trigger("dragover");
    await wrapper.get(".connector").trigger("dragleave");

    expect(wrapper.find(".connector.drop").exists()).toBe(false);
  });

  it("clears the drag state when a drag ends without a drop", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Agent");
    await wrapper.get(".node:not(.trigger)").trigger("dragstart");

    expect(wrapper.get(".node:not(.trigger)").classes()).toContain("dragging");

    await wrapper.get(".node:not(.trigger)").trigger("dragend");

    expect(wrapper.find(".dragging").exists()).toBe(false);
  });

  it("takes the name and enabled state from the bar", async () => {
    const wrapper = mount(Edit, { props });
    const name = wrapper.get(".name");
    const toggle = wrapper.get("craft-switch");

    Object.assign(name.element, { value: "Alpha" });
    await name.trigger("input");
    Object.assign(toggle.element, { checked: false });
    await toggle.trigger("change");

    expect((name.element as HTMLInputElement).value).toBe("Alpha");
    expect((toggle.element as HTMLInputElement).checked).toBe(false);
  });
});
