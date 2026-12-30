import { Head, router } from "@inertiajs/vue3";
import { flushPromises, mount } from "@vue/test-utils";
import type { DOMWrapper, VueWrapper } from "@vue/test-utils";
import { afterEach, describe, expect, it, vi } from "vitest";
import { nextTick } from "vue";
import Edit from "../../../resources/js/pages/Edit.vue";

afterEach(() => {
  vi.restoreAllMocks();
});

const props = {
  title: "New pipeline",
  id: null,
  indexUrl: "/admin/pipeline",
  sections: [
    { id: 1, name: "Blog", handle: "blog", entryTypeIds: [10] },
    { id: 2, name: "News", handle: "news", entryTypeIds: [11] },
  ],
  entryTypes: [
    {
      id: 10,
      name: "Article",
      handle: "article",
      hasTitleField: true,
      fields: [
        { handle: "summary", name: "Summary" },
        { handle: "body", name: "Body" },
      ],
    },
    {
      id: 11,
      name: "Video",
      handle: "video",
      hasTitleField: true,
      fields: [{ handle: "videoUrl", name: "Video URL" }],
    },
  ],
  sites: [
    { id: 1, name: "Default", handle: "default" },
    { id: 2, name: "French", handle: "fr" },
  ],
  authors: [
    { id: 5, name: "Ada Lovelace", handle: "ada" },
    { id: 6, name: "Grace Hopper", handle: "grace" },
  ],
};

/**
 * Adds a step of a type through the "+" at a connector slot.
 */
async function addStep(wrapper: VueWrapper, slot: number, type: string): Promise<void> {
  await wrapper.findAll(".add")[slot].trigger("click");

  const choice = wrapper
    .findAll(".menu .option")
    .find((button) => button.get(".option-label").text() === type);

  await choice?.trigger("click");
}

/**
 * Types a value into a control panel input.
 */
async function enter(input: DOMWrapper<Element>, value: string): Promise<void> {
  Object.assign(input.element, { value });
  await input.trigger("input");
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
    expect(wrapper.get("craft-action-item.cancel-pipeline[href]").attributes("href")).toBe(
      props.indexUrl,
    );
  });

  it("adds steps at a connector and selects the new one", async () => {
    const wrapper = mount(Edit, { props });

    expect(wrapper.get(".add").text()).toContain("Add your first step");

    await addStep(wrapper, 0, "Continue if");
    expect(wrapper.get(".add").text()).toBe("");

    await addStep(wrapper, 0, "AI text");

    expect(labels(wrapper)).toEqual(["AI text", "Continue if"]);
    expect(wrapper.get(".inspector h2").text()).toBe("AI text");
    expect(wrapper.find(".menu").exists()).toBe(false);
  });

  it("filters the picker by search and groups the matches", async () => {
    const wrapper = mount(Edit, { props });

    await wrapper.get(".add").trigger("click");

    expect(wrapper.findAll(".menu .group").map((group) => group.text())).toEqual([
      "Logic",
      "Entries",
      "Users",
      "AI",
      "Connect",
      "System",
    ]);

    await wrapper.get(".search").setValue("entr");

    expect(wrapper.findAll(".menu .option-label").map((option) => option.text())).toEqual([
      "Find entries",
      "Create entry",
      "Update entry",
      "Delete entry",
    ]);

    await wrapper.get(".search").setValue("zzz");

    expect(wrapper.get(".menu .none").text()).toBe("No steps match.");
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
      "http_request",
      "http_request_2",
    ]);
  });

  it("rejects a handle that starts with a number or is already used", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "AI text");
    await addStep(wrapper, 1, "HTTP request");

    const inputs = wrapper.findAll(".inspector craft-input");
    const input = inputs[inputs.length - 1];

    await enter(input, "1st");
    expect(wrapper.get(".problem").text()).toContain("cannot start with a number");
    expect(wrapper.findAll(".node:not(.trigger) .status")[1].classes()).toContain("is-error");
    expect(wrapper.findAll(".node:not(.trigger) .status")[1].attributes("title")).toBe(
      "Invalid handle",
    );

    await enter(input, "ai_text");
    expect(wrapper.get(".problem").text()).toContain("already uses");

    await enter(input, "summary");
    expect(wrapper.find(".problem").exists()).toBe(false);
    expect(wrapper.findAll(".node:not(.trigger) .kind")[1].text()).toBe("summary");
  });

  it("pans the canvas by dragging empty space and keeps the selection afterwards", async () => {
    const wrapper = mount(Edit, { props, attachTo: document.body });

    await addStep(wrapper, 0, "AI text");

    const canvas = wrapper.get<HTMLElement>(".canvas");

    canvas.element.scrollTop = 100;
    await canvas.trigger("mousedown", { button: 0, clientX: 50, clientY: 50 });
    document.dispatchEvent(new MouseEvent("mousemove", { clientX: 50, clientY: 20 }));
    document.dispatchEvent(new MouseEvent("mouseup"));
    await canvas.trigger("click");

    expect(canvas.element.scrollTop).toBe(130);
    expect(wrapper.find(".inspector .head").exists()).toBe(true);

    document.dispatchEvent(new MouseEvent("mousemove", { clientX: 0, clientY: 0 }));
    expect(canvas.element.scrollTop).toBe(130);

    wrapper.unmount();
  });

  it("does not pan when a drag starts on a node", async () => {
    const wrapper = mount(Edit, { props, attachTo: document.body });

    await addStep(wrapper, 0, "AI text");
    await wrapper.get(".node:not(.trigger)").trigger("mousedown", { button: 0 });
    document.dispatchEvent(new MouseEvent("mousemove", { clientX: 0, clientY: 40 }));

    expect(wrapper.get<HTMLElement>(".canvas").element.scrollTop).toBe(0);

    wrapper.unmount();
  });

  it("fits the canvas inside the nearest scrolling ancestor and removes its overflow", () => {
    const host = document.createElement("div");

    host.style.overflowY = "auto";
    document.body.append(host);
    host.getBoundingClientRect = () => ({ bottom: 800 }) as DOMRect;
    Object.defineProperty(host, "scrollHeight", { value: 900 });
    Object.defineProperty(host, "clientHeight", { value: 800 });

    const wrapper = mount(Edit, { props, attachTo: host });

    expect(wrapper.get<HTMLElement>(".canvas").element.style.height).toBe("676px");

    wrapper.unmount();
    host.remove();
  });

  it("sizes the canvas on mount and fits again on resize unless the height was set by hand", () => {
    const original = window.innerHeight;

    Object.defineProperty(window, "innerHeight", { value: 800, configurable: true });

    const wrapper = mount(Edit, { props });
    const canvas = wrapper.get<HTMLElement>(".canvas").element;

    try {
      expect(canvas.style.height).toBe("776px");

      Object.defineProperty(window, "innerHeight", { value: 1000, configurable: true });
      window.dispatchEvent(new Event("resize"));
      expect(canvas.style.height).toBe("976px");

      canvas.style.height = "500px";
      Object.defineProperty(window, "innerHeight", { value: 900, configurable: true });
      window.dispatchEvent(new Event("resize"));
      expect(canvas.style.height).toBe("500px");
    } finally {
      Object.defineProperty(window, "innerHeight", { value: original, configurable: true });
      wrapper.unmount();
    }
  });

  it("closes the picker when a click lands outside it", async () => {
    const wrapper = mount(Edit, { props, attachTo: document.body });

    await wrapper.get(".add").trigger("click");
    await wrapper.get(".menu").trigger("click");
    expect(wrapper.find(".menu").exists()).toBe(true);

    await wrapper.get(".canvas").trigger("click");
    expect(wrapper.find(".menu").exists()).toBe(false);

    wrapper.unmount();
  });

  it("removes the selected step", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "AI text");
    await wrapper.get('.inspector craft-button[variant="danger"]').trigger("click");

    expect(labels(wrapper)).toEqual([]);
    expect(wrapper.find(".hint").exists()).toBe(true);
  });

  it("closes the drawer with the close button and with Escape", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "AI text");
    await wrapper.get(".close").trigger("click");

    expect(wrapper.find(".inspector h2").exists()).toBe(false);

    await wrapper.get(".trigger").trigger("click");
    await wrapper.get(".inspector").trigger("keydown", { key: "Escape" });

    expect(wrapper.find(".inspector h2").exists()).toBe(false);
  });

  it("clears the selection when the canvas is clicked", async () => {
    const wrapper = mount(Edit, { props });

    await wrapper.get(".trigger").trigger("click");
    await wrapper.get(".canvas").trigger("click");

    expect(wrapper.find(".hint").exists()).toBe(true);
  });

  it("selects a step when it is clicked", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "AI text");
    await addStep(wrapper, 1, "Continue if");
    await wrapper.findAll(".node:not(.trigger)")[0].trigger("click");

    expect(wrapper.get(".inspector h2").text()).toBe("AI text");
  });

  it("reorders steps by dragging a node to a connector", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Continue if");
    await addStep(wrapper, 1, "AI text");
    await addStep(wrapper, 2, "Transform");

    await wrapper.findAll(".node:not(.trigger)")[0].trigger("dragstart");
    await wrapper.findAll(".connector")[3].trigger("dragover");

    expect(wrapper.findAll(".connector")[3].classes()).toContain("drop");
    expect(wrapper.findAll(".connector")[3].find(".drop-line").exists()).toBe(true);

    await wrapper.findAll(".connector")[3].trigger("drop");

    expect(labels(wrapper)).toEqual(["AI text", "Transform", "Continue if"]);
    expect(wrapper.find(".dragging").exists()).toBe(false);
    expect(wrapper.find(".connector.drop").exists()).toBe(false);

    await wrapper.findAll(".node:not(.trigger)")[2].trigger("dragstart");
    await wrapper.findAll(".connector")[0].trigger("drop");

    expect(labels(wrapper)).toEqual(["Continue if", "AI text", "Transform"]);
  });

  it("does not highlight the slots on either side of the dragged step", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Continue if");
    await addStep(wrapper, 1, "AI text");
    await wrapper.findAll(".node:not(.trigger)")[0].trigger("dragstart");

    await wrapper.findAll(".connector")[0].trigger("dragover");
    await wrapper.findAll(".connector")[1].trigger("dragover");

    expect(wrapper.find(".connector.drop").exists()).toBe(false);

    await wrapper.findAll(".connector")[2].trigger("dragover");

    expect(wrapper.findAll(".connector")[2].classes()).toContain("drop");
  });

  it("flags steps that still need setup and clears the flag once filled in", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Transform");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");
    expect(wrapper.get(".attention").text()).toBe("1 step needs attention");

    const prompt = wrapper.get(".setting craft-textarea");

    await enter(prompt, "Summarise");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");
    expect(wrapper.find(".attention").exists()).toBe(false);
  });

  it("offers no step data for a step whose output is not defined", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Send email");
    await addStep(wrapper, 1, "Transform");
    await wrapper.get(".open-editor").trigger("click");

    expect(wrapper.findAll(".editor-token").map((token) => token.text())).toEqual([
      "{{ manual.type }}",
      "{{ manual.time }}",
    ]);
  });

  it("offers entry data only for entry triggers", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Transform");
    await wrapper.get(".trigger").trigger("click");
    await wrapper.get("select.native").setValue("entrySaved");
    await wrapper.findAll(".node:not(.trigger)")[0].trigger("click");
    await wrapper.get(".open-editor").trigger("click");

    expect(wrapper.findAll(".editor-token").map((token) => token.text())).toEqual([
      "{{ entry_saved.type }}",
      "{{ entry_saved.time }}",
      "{{ entry_saved.data.entry.id }}",
      "{{ entry_saved.data.entry.title }}",
      "{{ entry_saved.data.entry.slug }}",
      "{{ entry_saved.data.entry.url }}",
      "{{ entry_saved.data.entry.status }}",
      "{{ entry_saved.data.changedFields }}",
    ]);
  });

  it("returns focus to the opener when the picker or the drawer closes", async () => {
    const wrapper = mount(Edit, { props, attachTo: document.body });

    await wrapper.get(".add").trigger("click");
    await wrapper.get(".search").trigger("keydown", { key: "Escape" });
    await nextTick();

    expect(wrapper.find(".menu").exists()).toBe(false);
    expect(document.activeElement).toBe(wrapper.get(".add").element);

    await addStep(wrapper, 0, "AI text");
    await nextTick();

    expect(document.activeElement).toBe(wrapper.get(".node:not(.trigger)").element);

    await wrapper.get(".close").trigger("click");
    await nextTick();

    expect(document.activeElement).toBe(wrapper.get(".node:not(.trigger)").element);

    wrapper.unmount();
  });

  it("only reads steps references inside Twig tags", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Send email");
    await enter(wrapper.findAll(".setting craft-input")[0], "hello@steps.acme.io");
    await enter(wrapper.findAll(".setting craft-input")[3], "Subject");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");
    expect(wrapper.find(".problem").exists()).toBe(false);
  });

  it("ignores local Twig set and for variables when checking broken references", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Find entries");
    await addStep(wrapper, 1, "Transform");
    await enter(
      wrapper.get(".setting craft-textarea"),
      "{% set row = find_entries.data.entries[0] %}{% for item in find_entries.data.entries %}{{ item.title }}:{{ row.id }}{% endfor %}",
    );

    expect(wrapper.find(".problem").exists()).toBe(false);
    expect(wrapper.findAll(".node:not(.trigger)")[1].get(".status").classes()).toContain("is-ok");
  });

  it("warns when a step reads a step that is no longer earlier", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "HTTP request");
    await addStep(wrapper, 1, "Transform");
    await enter(wrapper.get(".setting craft-textarea"), "{{ http_request.data.status }}");
    await wrapper.get(".move craft-button").trigger("click");

    expect(wrapper.get(".problem").text()).toContain("http_request");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-error");
  });

  it("edits condition expressions and transform templates in the editor modal with available data hints", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "HTTP request");
    await addStep(wrapper, 1, "Continue if");

    await wrapper.get(".open-editor").trigger("click");

    expect(wrapper.get(".editor-syntax-hint").text()).toContain("Twig expression");
    expect(wrapper.findAll(".editor-token").map((token) => token.text())).toEqual([
      "manual.type",
      "manual.time",
      "http_request.data.status",
      "http_request.data.headers",
      "http_request.data.body",
    ]);

    await wrapper.findAll(".editor-token")[2].trigger("click");
    await wrapper.get(".editor-cancel").trigger("click");
    expect((wrapper.get(".setting craft-textarea").element as HTMLTextAreaElement).value).toBe("");

    await wrapper.get(".open-editor").trigger("click");
    await wrapper.findAll(".editor-token")[2].trigger("click");
    await enter(wrapper.get(".editor-input"), "http_request.data.status == 200");
    await wrapper.get(".editor-apply").trigger("click");

    expect((wrapper.get(".setting craft-textarea").element as HTMLTextAreaElement).value).toBe(
      "http_request.data.status == 200",
    );

    await wrapper.get(".move craft-button").trigger("click");
    expect(wrapper.get(".problem").text()).toContain("http_request");

    await addStep(wrapper, 2, "Transform");
    expect(wrapper.get(".setting craft-field").attributes("help-text")).toContain("Twig");

    await wrapper.get(".open-editor").trigger("click");

    expect(wrapper.get(".editor-syntax-hint").text()).toContain("Twig template");
    expect(wrapper.findAll(".editor-token").map((token) => token.text())).toContain(
      "{{ http_request.data.body }}",
    );

    const bodyToken = wrapper
      .findAll(".editor-token")
      .find((token) => token.text() === "{{ http_request.data.body }}");

    expect(bodyToken).toBeDefined();
    await bodyToken?.trigger("click");
    await wrapper.get(".editor-apply").trigger("click");

    expect((wrapper.get(".setting craft-textarea").element as HTMLTextAreaElement).value).toBe(
      "{{ http_request.data.body }}",
    );

    await addStep(wrapper, 3, "Transform");
    await wrapper.get(".open-editor").trigger("click");
    const transformTokens = wrapper.findAll(".editor-token").map((token) => token.text());

    expect(transformTokens).toContain("{{ transform.data }}");
    expect(transformTokens).not.toContain("{{ transform.data.value }}");
    await wrapper.get(".editor-cancel").trigger("click");
  });

  it("configures create entry via the tabbed modal and shows a concise summary in the inspector", async () => {
    const post = vi.spyOn(router, "post").mockImplementation((_url, _data, options) => {
      options?.onStart?.();
      options?.onFinish?.();
    });

    const wrapper = mount(Edit, { props: { ...props, saveUrl: "/admin/pipeline" } });

    await enter(wrapper.get(".name"), "Create flow");
    await addStep(wrapper, 0, "Create entry");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");
    expect(wrapper.get(".entry-summary").text()).toContain("Not configured");

    await wrapper.get(".configure-entry-step").trigger("click");
    await wrapper.findAll('input[name="entry-step-section"]')[0].trigger("change");
    await wrapper.findAll('input[name="entry-step-type"]')[0].trigger("change");
    await wrapper.get(".entry-save-mode").setValue("live");
    await wrapper.get(".entry-status-mode").setValue("disabled");
    await wrapper.get(".tab-fields").trigger("click");
    await wrapper.get(".entry-title-input").setValue("New {{ manual.type }}");
    await wrapper.get(".mapping-control .mapping-input").setValue("Short summary");
    await wrapper.get(".entry-modal-apply").trigger("click");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");
    expect(wrapper.get(".entry-summary").text()).toContain("Blog → Article");
    expect(wrapper.get(".entry-summary").text()).toContain("Live · Disabled");

    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      expect.objectContaining({
        steps: [
          {
            handle: "create_entry",
            type: "createEntry",
            settings: {
              section: 1,
              entryType: 10,
              publish: true,
              enabled: false,
              title: "New {{ manual.type }}",
              fields: { summary: "Short summary" },
            },
          },
        ],
      }),
      expect.any(Object),
    );
  });

  it("loads createEntry steps saved with string handles and detects broken refs inside nested arrays", async () => {
    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 8,
        saveUrl: "/admin/pipeline/8",
        pipeline: {
          id: 8,
          name: "Handle load",
          enabled: true,
          triggers: [{ id: 1, handle: "manual", type: "manual", settings: {} }],
          steps: [
            {
              handle: "create_entry",
              type: "createEntry",
              settings: {
                section: "blog",
                entryType: "article",
                title: "Hi",
                fields: { specs: [{ val: "{{ missing.body }}" }] },
              },
            },
          ],
        },
      },
    });

    await wrapper.get(".node:not(.trigger)").trigger("click");
    expect(wrapper.get(".problem").text()).toContain("missing");
  });

  it("configures update entry with entry ID filter, section/type, status, and field mapping via the modal", async () => {
    const post = vi.spyOn(router, "post").mockImplementation((_url, _data, options) => {
      options?.onStart?.();
      options?.onFinish?.();
    });

    const wrapper = mount(Edit, { props: { ...props, saveUrl: "/admin/pipeline" } });

    await enter(wrapper.get(".name"), "Update flow");
    await addStep(wrapper, 0, "Update entry");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");
    expect(wrapper.get(".entry-summary").text()).toContain("Not set");
    expect(wrapper.get(".entry-summary").text()).toContain("Draft · Keep status");

    await wrapper.get(".configure-entry-step").trigger("click");
    await wrapper.get(".entry-id-input").setValue("{{ manual.entry.id }}");
    await wrapper.findAll('input[name="entry-step-section"]')[0].trigger("change");
    await wrapper.findAll('input[name="entry-step-type"]')[0].trigger("change");
    await wrapper.get(".entry-save-mode").setValue("live");
    await wrapper.get(".entry-status-mode").setValue("enabled");
    await wrapper.get(".tab-fields").trigger("click");
    await wrapper.get(".entry-title-input").setValue("Updated title");
    await wrapper.get(".mapping-control .mapping-input").setValue("Updated summary");
    await wrapper.get(".entry-modal-apply").trigger("click");

    expect(wrapper.get(".entry-summary").text()).toContain("{{ manual.entry.id }}");
    expect(wrapper.get(".entry-summary").text()).toContain("Live · Enabled");

    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      expect.objectContaining({
        steps: [
          {
            handle: "update_entry",
            type: "updateEntry",
            settings: {
              entry: "{{ manual.entry.id }}",
              section: 1,
              entryType: 10,
              publish: true,
              enabled: true,
              title: "Updated title",
              fields: { summary: "Updated summary" },
            },
          },
        ],
      }),
      expect.any(Object),
    );
  });

  it("configures find entries via the tabbed modal with scope, filters, and Twig array mode", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Find entries");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");
    expect(wrapper.get(".entry-summary").text()).toContain("All sections");

    await wrapper.get(".configure-find-entries").trigger("click");
    await wrapper.get(".find-limit-input").setValue("5");
    await wrapper.findAll(".picker-list")[0].findAll("input")[0].trigger("change");
    await wrapper.get(".tab-filters").trigger("click");
    await wrapper.get(".filter-search-input").setValue("hello");
    await wrapper.get(".find-modal-apply").trigger("click");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");
    expect(wrapper.get(".entry-summary").text()).toContain("Blog");
    expect(wrapper.get(".entry-summary").text()).toContain("1 filter");

    await wrapper.get(".configure-find-entries").trigger("click");
    await wrapper.get(".tab-filters").trigger("click");
    await wrapper.get(".mode-twig").trigger("click");
    await wrapper.get(".twig-criteria-input").setValue("{ search: missing.body }");
    await wrapper.get(".find-modal-apply").trigger("click");

    expect(wrapper.get(".entry-summary").text()).toContain("Twig array");
    expect(wrapper.get(".problem").text()).toContain("missing");
  });

  it("duplicates a step with its settings after the original", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Transform");

    const value = wrapper.get(".setting craft-textarea");

    await enter(value, "Hello");
    await wrapper
      .findAll(".inspector craft-button")
      .find((b) => b.text().includes("Duplicate"))
      ?.trigger("click");

    expect(labels(wrapper)).toEqual(["Transform", "Transform"]);
    expect(wrapper.findAll(".node:not(.trigger) .kind").map((n) => n.text())).toEqual([
      "transform",
      "transform_2",
    ]);
    expect((wrapper.get(".setting craft-textarea").element as HTMLTextAreaElement).value).toBe(
      "Hello",
    );
  });

  it("moves the selected step up and down from the drawer", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Continue if");
    await addStep(wrapper, 1, "AI text");

    const [up, down] = wrapper.findAll(".move craft-button");

    expect(down.attributes("disabled")).toBeDefined();

    await up.trigger("click");

    expect(labels(wrapper)).toEqual(["AI text", "Continue if"]);
    expect(wrapper.get(".inspector h2").text()).toBe("AI text");
    expect(wrapper.get("craft-visually-hidden").text()).toBe("AI text moved to position 1 of 2");
    expect(up.attributes("disabled")).toBeDefined();

    await down.trigger("click");

    expect(labels(wrapper)).toEqual(["Continue if", "AI text"]);
  });

  it("moves a focused step with Alt and the arrow keys", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Continue if");
    await addStep(wrapper, 1, "AI text");

    await wrapper.findAll(".node:not(.trigger)")[1].trigger("keydown", {
      key: "ArrowUp",
      altKey: true,
    });

    expect(labels(wrapper)).toEqual(["AI text", "Continue if"]);
    expect(wrapper.get("craft-visually-hidden").text()).toBe("AI text moved to position 1 of 2");

    await wrapper.findAll(".node:not(.trigger)")[0].trigger("keydown", {
      key: "ArrowUp",
      altKey: true,
    });
    await wrapper.findAll(".node:not(.trigger)")[0].trigger("keydown", { key: "ArrowDown" });

    expect(labels(wrapper)).toEqual(["AI text", "Continue if"]);
  });

  it("ignores a drop that did not start from a node", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "Continue if");
    await addStep(wrapper, 1, "AI text");
    await wrapper.findAll(".connector")[0].trigger("drop");

    expect(labels(wrapper)).toEqual(["Continue if", "AI text"]);
  });

  it("clears the drop highlight when the drag leaves a connector", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "AI text");
    await addStep(wrapper, 1, "Transform");
    await wrapper.get(".node:not(.trigger)").trigger("dragstart");

    const connector = wrapper.findAll(".connector")[2];

    await connector.trigger("dragover");
    expect(wrapper.find(".connector.drop").exists()).toBe(true);

    await connector.trigger("dragleave");
    expect(wrapper.find(".connector.drop").exists()).toBe(false);
  });

  it("clears the drag state when a drag ends without a drop", async () => {
    const wrapper = mount(Edit, { props });

    await addStep(wrapper, 0, "AI text");
    await wrapper.get(".node:not(.trigger)").trigger("dragstart");

    expect(wrapper.get(".node:not(.trigger)").classes()).toContain("dragging");

    await wrapper.get(".node:not(.trigger)").trigger("dragend");

    expect(wrapper.find(".dragging").exists()).toBe(false);
  });

  it("adds and removes multiple triggers while keeping at least one", async () => {
    const wrapper = mount(Edit, { props });

    await wrapper.get(".trigger").trigger("click");
    expect(wrapper.get('.inspector craft-button[variant="danger"]').attributes("disabled")).toBe(
      "true",
    );
    await wrapper.get('.inspector craft-button[variant="danger"]').trigger("click");
    expect(wrapper.findAll(".trigger")).toHaveLength(1);

    await wrapper.get(".add-trigger").trigger("click");

    expect(wrapper.findAll(".trigger")).toHaveLength(2);
    expect(wrapper.get('.inspector craft-button[variant="danger"]').attributes("disabled")).toBe(
      "false",
    );

    await wrapper.get("select.native").setValue("entrySaved");

    expect(wrapper.findAll(".trigger .label").map((node) => node.text())).toEqual([
      "Manual",
      "Entry saved",
    ]);

    await wrapper.get('.inspector craft-button[variant="danger"]').trigger("click");

    expect(wrapper.findAll(".trigger")).toHaveLength(1);
    expect(wrapper.get(".trigger .label").text()).toBe("Manual");
    expect(wrapper.find(".hint").exists()).toBe(true);
  });

  it("selects sections and dependent entry types via modals, and filters sites inline", async () => {
    const wrapper = mount(Edit, { props });

    await wrapper.get(".trigger").trigger("click");
    await wrapper.get("select.native").setValue("entryCreated");

    expect(wrapper.get(".trigger .about").text()).toBe("Select a section");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-setup");
    expect(wrapper.find(".choose-entry-types").exists()).toBe(false);

    await wrapper.get(".choose-sections").trigger("click");
    await wrapper.get(".modal-search").setValue("bl");
    expect(wrapper.findAll(".modal-list .choice").map((choice) => choice.text())).toEqual(["Blog"]);
    await wrapper.get(".modal-search").setValue("");

    const sectionBoxes = wrapper.findAll('.modal-list input[type="checkbox"]');
    await sectionBoxes[0].trigger("change");
    await wrapper.get(".modal-cancel").trigger("click");
    expect(wrapper.get(".trigger .about").text()).toBe("Select a section");

    await wrapper.get(".choose-sections").trigger("click");
    await wrapper.findAll('.modal-list input[type="checkbox"]')[0].trigger("change");
    await wrapper.get(".modal-apply").trigger("click");

    expect(wrapper.get(".trigger .about").text()).toBe("Blog");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-ok");

    await wrapper.get(".choose-entry-types").trigger("click");
    expect(wrapper.findAll(".modal-list .choice").map((choice) => choice.text())).toEqual([
      "All entry types",
      "Article",
    ]);
    await wrapper.findAll('.modal-list input[type="checkbox"]')[1].trigger("change");
    await wrapper.get(".modal-apply").trigger("click");

    expect(wrapper.get(".trigger .about").text()).toBe("Blog · Article");

    await wrapper.get(".choose-sections").trigger("click");
    await wrapper.findAll('.modal-list input[type="checkbox"]')[1].trigger("change");
    await wrapper.get(".modal-apply").trigger("click");

    expect(wrapper.get(".trigger .about").text()).toBe("Blog, News · Article");

    await wrapper.get(".choose-entry-types").trigger("click");
    expect(wrapper.findAll(".modal-list .choice").map((choice) => choice.text())).toEqual([
      "All entry types",
      "Article",
      "Video",
    ]);
    await wrapper.findAll('.modal-list input[type="checkbox"]')[2].trigger("change");
    await wrapper.get(".modal-apply").trigger("click");

    expect(wrapper.get(".trigger .about").text()).toBe("Blog, News · Article, Video");

    await wrapper.get(".choose-entry-types").trigger("click");
    await wrapper.findAll('.modal-list input[type="checkbox"]')[0].trigger("change");
    await wrapper.get(".modal-apply").trigger("click");
    expect(wrapper.get(".trigger .about").text()).toBe("Blog, News");

    await wrapper.get(".choose-entry-types").trigger("click");
    await wrapper.findAll('.modal-list input[type="checkbox"]')[1].trigger("change");
    await wrapper.get(".modal-apply").trigger("click");
    expect(wrapper.get(".trigger .about").text()).toBe("Blog, News · Article");

    await wrapper.get(".choose-sections").trigger("click");
    await wrapper.findAll('.modal-list input[type="checkbox"]')[0].trigger("change");
    await wrapper.get(".modal-apply").trigger("click");

    expect(wrapper.get(".trigger .about").text()).toBe("News");

    const siteBoxes = wrapper.findAll('.inspector input[type="checkbox"]');
    await siteBoxes[2].trigger("change");
    expect(wrapper.get(".trigger .about").text()).toBe("News · French");

    await siteBoxes[0].trigger("change");
    expect(wrapper.get(".trigger .about").text()).toBe("News");
    expect((siteBoxes[0].element as HTMLInputElement).checked).toBe(true);
  });

  it("configures schedule triggers with a date and time, repeat interval, or custom cron", async () => {
    const wrapper = mount(Edit, { props });

    await wrapper.get(".trigger").trigger("click");
    await wrapper.get("select.native").setValue("schedule");

    expect(wrapper.get(".trigger").classes()).toContain("active");
    expect(wrapper.get(".trigger .label").text()).toBe("Schedule");
    expect(wrapper.get(".trigger .about").text()).toBe("Pick date and time");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-setup");

    await wrapper.get('input[type="datetime-local"]').setValue("2026-12-25T09:30");

    expect(wrapper.get(".trigger .about").text()).toBe("2026-12-25 09:30");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-ok");

    const frequency = wrapper.findAll(".inspector select.native")[1];

    await frequency.setValue("hourly");
    expect(wrapper.get(".trigger .about").text()).toBe("Every hour");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-ok");

    await frequency.setValue("daily");
    await wrapper.get('input[type="time"]').setValue("08:15");
    expect(wrapper.get(".trigger .about").text()).toBe("Daily at 08:15");

    await frequency.setValue("weekly");
    await wrapper.findAll(".inspector select.native")[2].setValue("5");
    expect(wrapper.get(".trigger .about").text()).toBe("Weekly on Friday at 08:15");

    await frequency.setValue("monthly");
    await wrapper.get('input[type="number"]').setValue("0");
    expect(wrapper.get(".trigger .about").text()).toBe("Pick day and time");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-setup");

    await wrapper.get('input[type="number"]').setValue("15");
    expect(wrapper.get(".trigger .about").text()).toBe("Monthly on day 15 at 08:15");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-ok");

    await frequency.setValue("cron");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-setup");
    await enter(wrapper.get(".inspector craft-input"), "0 9 * * 1-5");
    expect(wrapper.get(".trigger .about").text()).toBe("0 9 * * 1-5");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-ok");
  });

  it("saves a new pipeline with canonical step types and serialized triggers", async () => {
    const post = vi.spyOn(router, "post").mockImplementation((_url, _data, options) => {
      options?.onStart?.();
      options?.onFinish?.();
    });

    const wrapper = mount(Edit, {
      props: { ...props, saveUrl: "/admin/pipeline" },
    });

    expect(wrapper.get(".save-pipeline").attributes("disabled")).toBe("true");
    expect(wrapper.get(".pipeline-actions-toggle").attributes("disabled")).toBeUndefined();
    expect(wrapper.find(".dry-run-toggle").exists()).toBe(false);
    expect(wrapper.find(".delete-pipeline").exists()).toBe(false);

    await enter(wrapper.get(".name"), "  Welcome flow  ");
    await wrapper.get(".trigger").trigger("click");
    await wrapper.get("select.native").setValue("entrySaved");
    await wrapper.get(".choose-sections").trigger("click");
    await wrapper.findAll('.modal-list input[type="checkbox"]')[0].trigger("change");
    await wrapper.get(".modal-apply").trigger("click");
    await addStep(wrapper, 0, "Transform");
    await enter(wrapper.get(".setting craft-textarea"), "Hello {{ entry_saved.entry.title }}");

    expect(wrapper.get(".save-pipeline").attributes("disabled")).toBe("false");

    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      {
        name: "Welcome flow",
        enabled: true,
        triggers: [
          {
            id: null,
            handle: "entry_saved",
            type: "entrySaved",
            settings: { sections: [1], entryTypes: [], sites: [] },
          },
        ],
        steps: [
          {
            handle: "transform",
            type: "transform",
            settings: { value: "Hello {{ entry_saved.entry.title }}" },
          },
        ],
      },
      expect.any(Object),
    );
  });

  it("loads an existing pipeline, updates it via PUT, shows server errors, and deletes it", async () => {
    const put = vi.spyOn(router, "put").mockImplementation((_url, _data, options) => {
      options?.onStart?.();
      options?.onError?.({
        name: "Name is invalid.",
        "steps.0":
          'Infinite loop detected: step "summarize" can trigger this pipeline\'s "entrySaved" trigger.',
      });
      options?.onFinish?.();
    });

    const del = vi.spyOn(router, "delete").mockImplementation(() => {});

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 7,
        saveUrl: "/admin/pipeline/7",
        deleteUrl: "/admin/pipeline/7",
        dryRunUrl: "/admin/pipeline/7/dry-run",
        pipeline: {
          id: 7,
          name: "Existing",
          enabled: false,
          triggers: [{ id: 12, type: "schedule", settings: { frequency: "hourly" } }],
          steps: [
            {
              handle: "check",
              type: "continueIf",
              settings: {
                expression: "true",
                publish: false,
                count: 2,
                schema: [{ name: "tag", type: "string" }],
              },
            },
          ],
        },
      },
    });

    expect((wrapper.get(".name").element as HTMLInputElement).value).toBe("Existing");
    expect(wrapper.get(".trigger .label").text()).toBe("Schedule");
    expect(labels(wrapper)).toEqual(["Continue if"]);
    expect(wrapper.get(".node:not(.trigger) .kind").text()).toBe("check");

    await wrapper.get(".save-pipeline").trigger("click");

    expect(put).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline/7",
      expect.objectContaining({
        name: "Existing",
        enabled: false,
        triggers: [
          expect.objectContaining({
            id: 12,
            type: "schedule",
            settings: expect.objectContaining({ frequency: "hourly" }),
          }),
        ],
        steps: [
          {
            handle: "check",
            type: "continueIf",
            settings: {
              expression: "true",
              publish: false,
              count: 2,
              schema: [{ name: "tag", type: "string" }],
            },
          },
        ],
      }),
      expect.any(Object),
    );
    expect(wrapper.findAll(".bar-notice .bar-error").map((node) => node.text())).toEqual([
      "Name is invalid.",
      'Infinite loop detected: step "summarize" can trigger this pipeline\'s "entrySaved" trigger.',
    ]);
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-error");

    await wrapper.get(".node:not(.trigger)").trigger("click");
    expect(wrapper.get(".inspector .problem").text()).toContain("Infinite loop detected");

    const confirmSpy = vi.spyOn(window, "confirm").mockReturnValue(true);

    await wrapper.get(".delete-pipeline").trigger("click");
    expect(del).toHaveBeenCalledExactlyOnceWith("/admin/pipeline/7");
    confirmSpy.mockRestore();
  });

  it("runs a dry run and displays step output or server errors", async () => {
    document.cookie = "XSRF-TOKEN=abc%3D123";

    const fetchMock = vi
      .spyOn(globalThis, "fetch")
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            id: 99,
            status: "succeeded",
            dryRun: true,
            error: null,
            steps: [
              {
                handle: "build",
                status: "succeeded",
                input: { value: "hi" },
                output: { value: "hi", dryRun: true },
                error: null,
                tokens: 12,
                durationMs: 4,
              },
            ],
          }),
          { status: 200, headers: { "Content-Type": "application/json" } },
        ),
      )
      .mockResolvedValueOnce(new Response("err", { status: 500 }))
      .mockRejectedValueOnce(new Error("offline"));

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 7,
        dryRunUrl: "/admin/pipeline/7/dry-run",
      },
    });

    await wrapper.get(".dry-run-toggle").trigger("click");
    await wrapper.get(".dry-run input[type='number']").setValue("42");
    await wrapper.get(".run-dry-run").trigger("click");
    await flushPromises();

    expect(fetchMock).toHaveBeenCalledWith(
      "/admin/pipeline/7/dry-run",
      expect.objectContaining({
        method: "POST",
        credentials: "same-origin",
        headers: expect.objectContaining({
          "X-XSRF-TOKEN": "abc=123",
        }),
        body: JSON.stringify({ entryId: 42 }),
      }),
    );
    expect(wrapper.get(".dry-run-summary craft-badge").text()).toBe("succeeded");
    expect(wrapper.get(".dry-run-output").text()).toContain('"dryRun": true');
    expect(wrapper.get(".dry-run-step-head").text()).toContain("12 tokens");

    await wrapper.get(".run-dry-run").trigger("click");
    await flushPromises();
    expect(wrapper.get(".dry-run .problem").text()).toBe("Dry run failed (500).");

    await wrapper.get(".run-dry-run").trigger("click");
    await flushPromises();
    expect(wrapper.get(".dry-run .problem").text()).toContain("Could not reach the server");
  });

  it("shows Run now only for manual triggers and posts to runUrl", async () => {
    document.cookie = "XSRF-TOKEN=abc%3D123";

    const fetchMock = vi
      .spyOn(globalThis, "fetch")
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ id: 12, status: "queued", dryRun: false }), {
          status: 200,
          headers: { "Content-Type": "application/json" },
        }),
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ error: "Pipeline is disabled." }), {
          status: 422,
          headers: { "Content-Type": "application/json" },
        }),
      )
      .mockRejectedValueOnce(new Error("offline"));

    const nonManual = mount(Edit, {
      props: {
        ...props,
        id: 7,
        runUrl: "/admin/pipeline/7/run",
        pipeline: {
          id: 7,
          name: "Entry only",
          enabled: true,
          triggers: [{ id: 1, type: "entrySaved", settings: { sections: [1] } }],
          steps: [],
        },
      },
    });

    expect(nonManual.find(".run-now-toggle").exists()).toBe(false);

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 7,
        runUrl: "/admin/pipeline/7/run",
        dryRunUrl: "/admin/pipeline/7/dry-run",
        pipeline: {
          id: 7,
          name: "Manual one",
          enabled: true,
          triggers: [{ id: 1, type: "manual", settings: {} }],
          steps: [],
        },
      },
    });

    await wrapper.get(".run-now-toggle").trigger("click");
    await wrapper.get(".run-now input[type='number']").setValue("42");
    await wrapper.get(".run-now-submit").trigger("click");
    await flushPromises();

    expect(fetchMock).toHaveBeenCalledWith(
      "/admin/pipeline/7/run",
      expect.objectContaining({
        method: "POST",
        credentials: "same-origin",
        headers: expect.objectContaining({
          "X-XSRF-TOKEN": "abc=123",
        }),
        body: JSON.stringify({ entryId: 42 }),
      }),
    );
    expect(wrapper.get(".run-now-queued").text()).toContain("Queued run #12.");

    await wrapper.get(".run-now-submit").trigger("click");
    await flushPromises();
    expect(wrapper.get(".run-now .problem").text()).toBe("Pipeline is disabled.");

    await wrapper.get(".run-now-submit").trigger("click");
    await flushPromises();
    expect(wrapper.get(".run-now .problem").text()).toContain("Could not reach the server");

    await wrapper.get(".dry-run-toggle").trigger("click");
    expect(wrapper.find(".run-now").exists()).toBe(false);
    expect(wrapper.find(".dry-run").exists()).toBe(true);
  });

  it("sets the browser title via Inertia Head from the pipeline name or falls back to New pipeline", async () => {
    const wrapper = mount(Edit, { props: { ...props, title: null } });

    expect(wrapper.getComponent(Head).props("title")).toBe("New pipeline");

    await enter(wrapper.get(".name"), "  Notify editors  ");
    expect(wrapper.getComponent(Head).props("title")).toBe("Notify editors");
  });

  it("configures Agent steps via modal and exposes dynamic text, json, and schema outputs to later steps", async () => {
    const wrapper = mount(Edit, {
      props: {
        ...props,
        ai: {
          defaultProvider: "openai",
          defaultModel: "gpt-4o",
          providers: [
            {
              handle: "openai",
              driver: "openai",
              missingKey: false,
              models: [{ value: "gpt-4o", hint: "Default" }],
            },
            {
              handle: "anthropic",
              driver: "anthropic",
              missingKey: false,
              models: [{ value: "claude-sonnet", hint: "Default" }],
            },
          ],
        },
      },
    });

    await addStep(wrapper, 0, "AI text");
    expect(wrapper.get(".entry-summary").text()).toContain("Craft default (openai)");
    expect(wrapper.get(".entry-summary").text()).toContain("Craft default (gpt-4o)");
    expect(wrapper.get(".entry-summary").text()).toContain("Text");

    await wrapper.get(".configure-agent-step").trigger("click");
    await wrapper.get(".agent-prompt-input").setValue("Extract summary");

    const tabs = wrapper.findAll(".agent-step-modal .modal-tab");

    await tabs[1].trigger("click");
    await wrapper.get(".agent-provider-select").setValue("anthropic");
    await wrapper.get(".agent-model-input").trigger("focus");
    await wrapper.get(".model-suggestion").trigger("click");

    await tabs[2].trigger("click");
    await wrapper.get(".format-json-btn").trigger("click");
    await wrapper.get(".agent-modal-apply").trigger("click");

    expect(wrapper.get(".entry-summary").text()).toContain("anthropic");
    expect(wrapper.get(".entry-summary").text()).toContain("claude-sonnet");
    expect(wrapper.get(".entry-summary").text()).toContain("JSON (free-form)");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");

    await addStep(wrapper, 1, "Transform");
    await wrapper.get(".open-editor").trigger("click");

    expect(wrapper.findAll(".editor-token").map((token) => token.text())).toContain(
      "{{ ai_text.data.text }}",
    );
    expect(wrapper.findAll(".editor-token").map((token) => token.text())).toContain(
      "{{ ai_text.data.json }}",
    );

    await wrapper.get(".editor-cancel").trigger("click");
    await wrapper.findAll(".node:not(.trigger)")[0].trigger("click");
    await wrapper.get(".configure-agent-step").trigger("click");
    await wrapper.findAll(".agent-step-modal .modal-tab")[2].trigger("click");
    await wrapper
      .get(".agent-schema-input")
      .setValue('{"type":"object","properties":{"summary":{"type":"string"}}}');
    await wrapper.get(".agent-modal-apply").trigger("click");

    expect(wrapper.get(".entry-summary").text()).toContain("JSON (1 field)");

    await wrapper.findAll(".node:not(.trigger)")[1].trigger("click");
    await wrapper.get(".open-editor").trigger("click");

    expect(wrapper.findAll(".editor-token").map((token) => token.text())).toContain(
      "{{ ai_text.data.summary }}",
    );
    expect(wrapper.findAll(".editor-token").map((token) => token.text())).not.toContain(
      "{{ ai_text.data.json }}",
    );
  });

  it("configures HTTP request via modal and exposes responseSchema paths to later steps", async () => {
    const wrapper = mount(Edit, {
      props: {
        ...props,
        testHttpUrl: "/admin/pipeline/test-http",
        envVars: [{ name: "$API_KEY", hint: "••••••" }],
      },
    });

    await addStep(wrapper, 0, "HTTP request");
    expect(wrapper.get(".entry-summary").text()).toContain("GET");
    expect(wrapper.get(".entry-summary").text()).toContain("Not set");

    await wrapper.get(".configure-http-step").trigger("click");
    await wrapper.get(".http-method-select").setValue("POST");
    await wrapper.get(".http-url-input").setValue("https://api.example.com/items");

    const tabs = wrapper.findAll(".http-request-modal .modal-tab");

    await tabs[1].trigger("click");
    await wrapper.get(".http-auth-type").setValue("bearer");
    await wrapper.get(".auth-env-btn").trigger("click");
    await wrapper.get(".env-option").trigger("click");

    await tabs[2].trigger("click");
    await wrapper.get(".http-schema-input").setValue(
      JSON.stringify({
        type: "object",
        properties: {
          id: { type: "string" },
          author: { type: "object", properties: { name: { type: "string" } } },
        },
      }),
    );
    await wrapper.get(".http-modal-apply").trigger("click");

    expect(wrapper.get(".entry-summary").text()).toContain("POST");
    expect(wrapper.get(".entry-summary").text()).toContain("Bearer token");
    expect(wrapper.get(".entry-summary").text()).toContain("Schema (2 fields)");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");

    await addStep(wrapper, 1, "Transform");
    await wrapper.get(".open-editor").trigger("click");

    const tokens = wrapper.findAll(".editor-token").map((token) => token.text());

    expect(tokens).toContain("{{ http_request.data.status }}");
    expect(tokens).toContain("{{ http_request.data.body }}");
    expect(tokens).toContain("{{ http_request.data.body.id }}");
    expect(tokens).toContain("{{ http_request.data.body.author.name }}");
  });

  it("configures Send email with comma-separated To, CC, BCC, Subject and Body", async () => {
    const post = vi.spyOn(router, "post").mockImplementation((_url, _data, options) => {
      options?.onStart?.();
      options?.onFinish?.();
    });

    const wrapper = mount(Edit, { props: { ...props, saveUrl: "/admin/pipeline" } });

    await addStep(wrapper, 0, "Send email");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");

    const fields = wrapper.findAll(".setting craft-input");
    await enter(fields[0], "a@example.com, b@example.com");
    await enter(fields[1], "cc1@example.com, cc2@example.com");
    await enter(fields[2], "bcc@example.com");
    await enter(fields[3], "Alert for {{ manual.entry.title }}");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");

    await wrapper.get(".open-editor").trigger("click");
    await wrapper.get(".editor-input").setValue("Hello {{ manual.entry.title }}");
    await wrapper.get(".editor-apply").trigger("click");

    await enter(wrapper.get(".name"), "Email pipeline");
    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      expect.objectContaining({
        name: "Email pipeline",
        steps: [
          {
            handle: "send_email",
            type: "sendEmail",
            settings: {
              to: "a@example.com, b@example.com",
              cc: "cc1@example.com, cc2@example.com",
              bcc: "bcc@example.com",
              subject: "Alert for {{ manual.entry.title }}",
              body: "Hello {{ manual.entry.title }}",
            },
          },
        ],
      }),
      expect.any(Object),
    );
  });

  it("inserts paired loop start/end nodes, exposes loop data only inside, prevents nesting, and removes both together", async () => {
    const post = vi.spyOn(router, "post").mockImplementation((_url, _data, options) => {
      options?.onStart?.();
      options?.onFinish?.();
    });

    const wrapper = mount(Edit, { props: { ...props, saveUrl: "/admin/pipeline" } });

    await addStep(wrapper, 0, "Loop");

    const nodes = () => wrapper.findAll(".node:not(.trigger)");
    expect(nodes()).toHaveLength(2);
    expect(nodes()[0].classes()).toContain("is-loop-start");
    expect(nodes()[1].classes()).toContain("is-loop-end");
    expect(nodes()[0].get(".status").classes()).toContain("is-setup");
    expect(nodes()[1].get(".status").classes()).toContain("is-ok");

    await enter(wrapper.get(".setting craft-textarea"), "1..3");
    await enter(wrapper.get(".setting craft-input"), "0");
    expect(nodes()[0].get(".status").classes()).toContain("is-setup");

    await enter(wrapper.get(".setting craft-input"), "10");
    expect(nodes()[0].get(".status").classes()).toContain("is-ok");

    await wrapper.findAll(".add")[1].trigger("click");
    const insideOptions = wrapper.findAll(".option .option-label").map((el) => el.text());
    expect(insideOptions).not.toContain("Loop");
    expect(insideOptions).not.toContain("Loop end");

    await wrapper
      .findAll(".option")
      .find((option) => option.text().includes("Transform"))
      ?.trigger("click");

    expect(nodes()).toHaveLength(3);
    expect(nodes()[1].classes()).toContain("in-loop");

    await wrapper.get(".open-editor").trigger("click");
    const insideTokens = wrapper.findAll(".editor-token").map((token) => token.text());
    expect(insideTokens).toContain("{{ loop.item }}");
    expect(insideTokens).toContain("{{ loop.index }}");
    expect(insideTokens).toContain("{{ loop.count }}");
    expect(insideTokens).toContain("{{ loop.first }}");
    expect(insideTokens).toContain("{{ loop.last }}");
    await wrapper.get(".editor-input").setValue("Item {{ loop.item }}");
    await wrapper.get(".editor-apply").trigger("click");

    await addStep(wrapper, 3, "Transform");
    await wrapper.get(".open-editor").trigger("click");
    const outsideTokens = wrapper.findAll(".editor-token").map((token) => token.text());
    expect(outsideTokens).not.toContain("{{ loop.item }}");
    expect(outsideTokens).toContain("{{ loop_end.data.iterations }}");
    expect(outsideTokens).toContain("{{ loop_end.data.skipped }}");
    await wrapper.get(".editor-input").setValue("Done {{ loop_end.data.iterations }}");
    await wrapper.get(".editor-apply").trigger("click");

    await enter(wrapper.get(".name"), "Loop pipeline");
    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      expect.objectContaining({
        name: "Loop pipeline",
        steps: [
          {
            handle: "loop_start",
            type: "loopStart",
            settings: { items: "1..3", maxIterations: "10" },
          },
          {
            handle: "transform",
            type: "transform",
            settings: { value: "Item {{ loop.item }}" },
          },
          {
            handle: "loop_end",
            type: "loopEnd",
            settings: {},
          },
          {
            handle: "transform_2",
            type: "transform",
            settings: { value: "Done {{ loop_end.data.iterations }}" },
          },
        ],
      }),
      expect.any(Object),
    );

    await nodes()[2].trigger("click");
    expect(wrapper.find(".inspector").text()).toContain("loop_start");
    expect(wrapper.find(".inspector").text()).not.toContain("Duplicate");
    await wrapper.get('.inspector craft-button[variant="danger"]').trigger("click");

    expect(nodes()).toHaveLength(2);
    expect(nodes().map((node) => node.get(".kind").text())).toEqual(["transform", "transform_2"]);
  });

  it("supports custom registered steps with fields, sanitized handles and outputs", async () => {
    const post = vi.spyOn(router, "post").mockImplementation(() => undefined);

    const wrapper = mount(Edit, {
      props: {
        ...props,
        saveUrl: "/admin/pipeline",
        customSteps: [
          {
            type: "sync3rdParty",
            label: "3rd-Party: Sync",
            group: "My Integrations",
            about: "Push to external system",
            fields: [
              { key: "target", label: "Target", help: "Destination ID." },
              { key: "payload", label: "Payload", editor: "template" },
              { key: "note", label: "Note", optional: true, plain: true },
            ],
            outputs: ["remoteId", "synced"],
          },
        ],
      },
    });

    await wrapper.get(".add").trigger("click");
    expect(wrapper.findAll(".menu .group").map((group) => group.text())).toContain(
      "My Integrations",
    );

    await wrapper
      .findAll(".menu .option")
      .find((button) => button.get(".option-label").text() === "3rd-Party: Sync")
      ?.trigger("click");

    const stepNode = wrapper.get(".node:not(.trigger)");
    expect(stepNode.get(".tile").classes()).toContain("tone-my-integrations");
    expect(stepNode.get(".label").text()).toBe("3rd-Party: Sync");
    expect(stepNode.get(".kind").text()).toBe("step_3rd_party_sync");
    expect(stepNode.get(".status").attributes("aria-label")).toBe("Needs setup");

    const inputs = wrapper.findAll(".inspector .setting craft-input");
    await enter(inputs[0], "crm-1");
    await wrapper.get(".open-editor").trigger("click");
    await wrapper.get(".editor-input").setValue("{{ manual.type }}");
    await wrapper.get(".editor-apply").trigger("click");

    expect(stepNode.get(".status").attributes("aria-label")).toBe("Ready");

    await addStep(wrapper, 1, "Transform");
    await wrapper.get(".open-editor").trigger("click");
    const tokens = wrapper.findAll(".editor-token").map((token) => token.text());

    expect(tokens).toContain("{{ step_3rd_party_sync.data.remoteId }}");
    expect(tokens).toContain("{{ step_3rd_party_sync.data.synced }}");

    await wrapper.get(".editor-input").setValue("{{ step_3rd_party_sync.data.remoteId }}");
    await wrapper.get(".editor-apply").trigger("click");

    await enter(wrapper.get(".name"), "Custom flow");
    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      expect.objectContaining({
        name: "Custom flow",
        steps: [
          {
            handle: "step_3rd_party_sync",
            type: "sync3rdParty",
            settings: { target: "crm-1", payload: "{{ manual.type }}" },
          },
          {
            handle: "transform",
            type: "transform",
            settings: { value: "{{ step_3rd_party_sync.data.remoteId }}" },
          },
        ],
      }),
      expect.any(Object),
    );
  });

  it("highlights missing required fields and excludes Single sections from entryCreated triggers", async () => {
    const sections = [
      { id: 1, name: "Blog", handle: "blog", type: "channel" as const, entryTypeIds: [10] },
      { id: 2, name: "Homepage", handle: "homepage", type: "single" as const, entryTypeIds: [20] },
    ];

    const entryTypes = [
      { id: 10, name: "Post", handle: "post" },
      { id: 20, name: "Home", handle: "home" },
    ];

    const wrapper = mount(Edit, {
      props: { ...props, sections, entryTypes },
    });

    expect(wrapper.get(".name").classes()).toContain("is-missing");
    await enter(wrapper.get(".name"), "Valid name");
    expect(wrapper.get(".name").classes()).not.toContain("is-missing");

    await wrapper.get(".node.trigger").trigger("click");
    await wrapper.get(".inspector select.native").setValue("entrySaved");
    expect(wrapper.get(".filter-summary").classes()).toContain("is-missing");

    await wrapper.get(".choose-sections").trigger("click");
    expect(wrapper.findAll(".filter-modal .choice").map((node) => node.text())).toEqual([
      "Blog",
      "Homepage",
    ]);
    await wrapper.findAll('.filter-modal input[type="checkbox"]')[1].setValue(true);
    await wrapper.get(".filter-modal .modal-apply").trigger("click");
    expect(wrapper.get(".filter-summary").classes()).not.toContain("is-missing");

    await wrapper.get(".inspector select.native").setValue("entryCreated");
    expect(wrapper.get(".filter-summary").classes()).toContain("is-missing");

    await wrapper.get(".choose-sections").trigger("click");
    expect(wrapper.findAll(".filter-modal .choice").map((node) => node.text())).toEqual(["Blog"]);
    await wrapper.get(".filter-modal .modal-cancel").trigger("click");

    await addStep(wrapper, 0, "Transform");
    expect(wrapper.get(".setting").classes()).toContain("is-missing");

    await enter(wrapper.get(".setting craft-textarea"), "Hello");
    expect(wrapper.get(".setting").classes()).not.toContain("is-missing");
  });

  it("pauses and resumes a saved pipeline and shows the paused banner", async () => {
    const fetchMock = vi
      .spyOn(globalThis, "fetch")
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            pausedAt: "2026-12-24T12:00:00+00:00",
            pausedReason: "Paused manually.",
          }),
          { status: 200, headers: { "Content-Type": "application/json" } },
        ),
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ pausedAt: null, pausedReason: null }), {
          status: 200,
          headers: { "Content-Type": "application/json" },
        }),
      );

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 7,
        saveUrl: "/admin/pipeline/7",
        pauseUrl: "/admin/pipeline/7/pause",
        resumeUrl: "/admin/pipeline/7/resume",
        pipeline: {
          id: 7,
          name: "Order sync",
          enabled: true,
          pausedAt: null,
          pausedReason: null,
          triggers: [{ id: 1, type: "manual", settings: {} }],
          steps: [],
        },
      },
    });

    expect(wrapper.find(".paused-banner").exists()).toBe(false);
    expect(wrapper.find(".pause-pipeline").exists()).toBe(true);
    expect(wrapper.find(".resume-pipeline").exists()).toBe(false);

    await wrapper.get(".pause-pipeline").trigger("click");
    await flushPromises();

    expect(fetchMock).toHaveBeenNthCalledWith(
      1,
      "/admin/pipeline/7/pause",
      expect.objectContaining({ method: "POST" }),
    );
    expect(wrapper.get(".paused-banner").text()).toContain("Paused");
    expect(wrapper.get(".paused-reason").text()).toBe("Paused manually.");
    expect(wrapper.find(".pause-pipeline").exists()).toBe(false);
    expect(wrapper.find(".resume-pipeline").exists()).toBe(true);

    await wrapper.get(".resume-pipeline-button").trigger("click");
    await flushPromises();

    expect(fetchMock).toHaveBeenNthCalledWith(
      2,
      "/admin/pipeline/7/resume",
      expect.objectContaining({ method: "POST" }),
    );
    expect(wrapper.find(".paused-banner").exists()).toBe(false);
    expect(wrapper.find(".pause-pipeline").exists()).toBe(true);
  });

  it("shows an error when pausing or resuming fails", async () => {
    vi.spyOn(globalThis, "fetch")
      .mockResolvedValueOnce(new Response("error", { status: 500 }))
      .mockRejectedValueOnce(new Error("offline"));

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 7,
        saveUrl: "/admin/pipeline/7",
        pauseUrl: "/admin/pipeline/7/pause",
        resumeUrl: "/admin/pipeline/7/resume",
        pipeline: {
          id: 7,
          name: "Order sync",
          enabled: true,
          pausedAt: "2026-12-24T12:00:00+00:00",
          pausedReason: "Cap reached",
          triggers: [{ id: 1, type: "manual", settings: {} }],
          steps: [],
        },
      },
    });

    expect(wrapper.get(".paused-reason").text()).toBe("Cap reached");

    await wrapper.get(".resume-pipeline-button").trigger("click");
    await flushPromises();

    expect(wrapper.get(".pause-error").text()).toContain("Could not resume pipeline (500).");
    expect(wrapper.find(".paused-banner").exists()).toBe(true);

    await wrapper.get(".resume-pipeline-button").trigger("click");
    await flushPromises();

    expect(wrapper.get(".pause-error").text()).toContain(
      "Could not reach the server to resume the pipeline.",
    );
  });

  it("configures an AI image step and updates its status and inspector summary", async () => {
    const wrapper = mount(Edit, {
      props: {
        ...props,
        volumes: [{ id: 3, name: "Generated", handle: "generated" }],
        aiImage: {
          defaultProvider: "openai",
          defaultModel: "gpt-image-1",
          providers: [
            {
              handle: "openai",
              driver: "openai",
              missingKey: false,
              models: [{ value: "gpt-image-1", hint: "Default" }],
            },
          ],
        },
      },
    });

    await addStep(wrapper, 0, "AI image");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("Craft default (openai)");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("Volume root");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("ai-image (auto)");

    await wrapper.get(".configure-ai-image-step").trigger("click");
    await wrapper.get(".ai-image-prompt-input").setValue("Banner for {{ manual.entry.title }}");

    const modalTabs = wrapper.findAll(".ai-image-step-modal .modal-tab");

    await modalTabs[1].trigger("click");
    await wrapper.get(".ai-image-volume-select").setValue("generated");
    await wrapper.get(".ai-image-folder-input").setValue("banners");
    await wrapper.get(".ai-image-filename-input").setValue("hero");
    await wrapper.get(".ai-image-format-select").setValue("webp");
    await wrapper.get(".ai-image-modal-apply").trigger("click");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("Generated");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("banners");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("hero.webp");
  });

  it("lets a transform step switch output format to JSON and saves it", async () => {
    const post = vi.spyOn(router, "post").mockImplementation((_url, _data, options) => {
      options?.onStart?.();
      options?.onFinish?.();
    });

    const wrapper = mount(Edit, { props: { ...props, saveUrl: "/admin/pipeline" } });

    await enter(wrapper.get(".name"), "JSON transform");
    await addStep(wrapper, 0, "Transform");

    const formatSelect = wrapper.get(".setting select.native");

    expect((formatSelect.element as HTMLSelectElement).value).toBe("text");

    await formatSelect.setValue("json");
    await enter(
      wrapper.get(".setting craft-textarea"),
      '{"title": "{{ manual.entry.title|e(\'js\') }}"}',
    );
    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledWith(
      "/admin/pipeline",
      expect.objectContaining({
        steps: [
          expect.objectContaining({
            type: "transform",
            settings: {
              outputFormat: "json",
              value: '{"title": "{{ manual.entry.title|e(\'js\') }}"}',
            },
          }),
        ],
      }),
      expect.any(Object),
    );
  });

  it("customizes trigger handles, deduplicates across triggers and steps, rejects reserved handles, and exposes custom entry fields", async () => {
    const post = vi.spyOn(router, "post").mockImplementation((_url, _data, options) => {
      options?.onStart?.();
      options?.onFinish?.();
    });

    const wrapper = mount(Edit, { props: { ...props, saveUrl: "/admin/pipeline" } });

    await enter(wrapper.get(".name"), "Multi trigger");
    await wrapper.get(".trigger").trigger("click");
    await wrapper.get("select.native").setValue("entrySaved");
    await wrapper.get(".choose-sections").trigger("click");
    await wrapper.findAll('.modal-list input[type="checkbox"]')[0].trigger("change");
    await wrapper.get(".modal-apply").trigger("click");

    expect(wrapper.get(".trigger .kind").text()).toBe("entry_saved");

    await enter(wrapper.get('.inspector craft-field[label="Handle"] craft-input'), "loop");
    expect(wrapper.get(".problem").text()).toContain("reserved");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-error");

    await enter(wrapper.get('.inspector craft-field[label="Handle"] craft-input'), "blog_saved");
    expect(wrapper.find(".problem").exists()).toBe(false);

    await wrapper.get(".add-trigger").trigger("click");
    expect(wrapper.findAll(".trigger .kind").map((el) => el.text())).toEqual([
      "blog_saved",
      "manual",
    ]);

    await addStep(wrapper, 0, "Transform");
    await wrapper.get(".open-editor").trigger("click");
    const tokens = wrapper.findAll(".editor-token").map((token) => token.text());

    expect(tokens).toContain("{{ blog_saved.data.entry.title }}");
    expect(tokens).toContain("{{ blog_saved.data.entry.summary }}");
    expect(tokens).toContain("{{ manual.type }}");

    await wrapper.get(".editor-input").setValue("{{ blog_saved.data.entry.summary }}");
    await wrapper.get(".editor-apply").trigger("click");
    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledWith(
      "/admin/pipeline",
      expect.objectContaining({
        triggers: [
          expect.objectContaining({ handle: "blog_saved", type: "entrySaved" }),
          expect.objectContaining({ handle: "manual", type: "manual" }),
        ],
      }),
      expect.any(Object),
    );
  });

  it("handles entry types without fields, blocks save on unpaired loops, ignores non-tag text and schemas in brokenRefs, clears stale dry-run results, and confirms delete", async () => {
    const confirmSpy = vi.spyOn(window, "confirm").mockReturnValue(false);
    const delSpy = vi.spyOn(router, "delete").mockImplementation(() => {});

    const fetchMock = vi
      .fn()
      .mockResolvedValueOnce({
        ok: true,
        status: 200,
        json: async () => ({
          id: 1,
          status: "succeeded",
          dryRun: true,
          error: null,
          startedAt: null,
          finishedAt: null,
          steps: [],
        }),
      })
      .mockResolvedValueOnce({
        ok: false,
        status: 500,
        json: async () => ({ message: "Server blew up" }),
      });

    vi.stubGlobal("fetch", fetchMock);

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 12,
        saveUrl: "/admin/pipeline/12",
        deleteUrl: "/admin/pipeline/12",
        dryRunUrl: "/admin/pipeline/12/dry-run",
        sections: [{ id: 1, name: "Blog", handle: "blog", type: "channel", entryTypeIds: [10] }],
        entryTypes: [{ id: 10, name: "Post", handle: "post", hasTitleField: true }],
        pipeline: {
          id: 12,
          name: "Review checks",
          enabled: true,
          triggers: [
            { id: 1, handle: "blog_saved", type: "entrySaved", settings: { sections: [1] } },
          ],
          steps: [
            {
              handle: "check",
              type: "continueIf",
              settings: { expression: "{% if blog_saved.data.entry.id %}yes.ok{% endif %}" },
            },
            {
              handle: "ask",
              type: "agent",
              settings: {
                prompt: "Hi",
                schema: {
                  type: "object",
                  properties: { note: { type: "string", description: "{{ bogus.ref }}" } },
                },
              },
            },
            { handle: "unclosed", type: "loopStart", settings: { items: "1..3" } },
          ],
        },
      },
    });

    const stepStatuses = wrapper.findAll(".node:not(.trigger) .status");

    expect(stepStatuses[0].classes()).toContain("is-ok");
    expect(stepStatuses[1].classes()).toContain("is-ok");
    expect(stepStatuses[2].classes()).toContain("is-error");
    expect(wrapper.get(".save-pipeline").attributes("disabled")).toBeDefined();

    await wrapper.get(".delete-pipeline").trigger("click");
    expect(confirmSpy).toHaveBeenCalledOnce();
    expect(delSpy).not.toHaveBeenCalled();

    await wrapper.get(".dry-run-toggle").trigger("click");
    await wrapper.get(".run-dry-run").trigger("click");
    await flushPromises();
    expect(wrapper.find(".dry-run-result").exists()).toBe(true);

    await wrapper.get(".run-dry-run").trigger("click");
    await flushPromises();
    expect(wrapper.get(".dry-run .problem").text()).toContain("Server blew up");
    expect(wrapper.find(".dry-run-result").exists()).toBe(false);

    vi.unstubAllGlobals();
    confirmSpy.mockRestore();
  });

  it("exposes Duplicate and Export JSON actions for saved pipelines", async () => {
    const postSpy = vi.spyOn(router, "post").mockImplementation(() => {});

    const unsaved = mount(Edit, { props });
    expect(unsaved.find(".duplicate-pipeline").exists()).toBe(false);
    expect(unsaved.find(".export-pipeline").exists()).toBe(false);

    const saved = mount(Edit, {
      props: {
        ...props,
        id: 7,
        duplicateUrl: "/admin/pipeline/7/duplicate",
        exportUrl: "/admin/pipeline/7/export",
      },
    });

    expect(saved.get(".export-pipeline").attributes("href")).toBe("/admin/pipeline/7/export");

    await saved.get(".duplicate-pipeline").trigger("click");
    expect(postSpy).toHaveBeenCalledExactlyOnceWith("/admin/pipeline/7/duplicate");
    postSpy.mockRestore();
  });

  it("sends selected trigger, site, and skipAi options on dry run and manual run", async () => {
    const fetchMock = vi
      .spyOn(globalThis, "fetch")
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({ id: 10, status: "succeeded", dryRun: true, error: null, steps: [] }),
          { status: 200, headers: { "Content-Type": "application/json" } },
        ),
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ id: 11, status: "queued", dryRun: false }), {
          status: 200,
          headers: { "Content-Type": "application/json" },
        }),
      );

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 7,
        dryRunUrl: "/admin/pipeline/7/dry-run",
        runUrl: "/admin/pipeline/7/run",
        sites: [
          { id: 1, name: "English", handle: "en" },
          { id: 2, name: "French", handle: "fr" },
        ],
        pipeline: {
          id: 7,
          name: "Multi",
          enabled: true,
          triggers: [
            { id: 1, handle: "manual_one", type: "manual", settings: {} },
            { id: 2, handle: "manual_two", type: "manual", settings: {} },
          ],
          steps: [{ handle: "ai", type: "agent", settings: { prompt: "hi" } }],
        },
      },
    });

    await wrapper.get(".dry-run-toggle").trigger("click");
    await wrapper.get(".dry-run-trigger").setValue("manual_two");
    await wrapper.get(".dry-run-site").setValue("2");
    await wrapper.get(".dry-run-skip-ai-input").setValue(true);
    await wrapper.get(".run-dry-run").trigger("click");
    await flushPromises();

    expect(fetchMock).toHaveBeenNthCalledWith(
      1,
      "/admin/pipeline/7/dry-run",
      expect.objectContaining({
        body: JSON.stringify({
          entryId: null,
          siteId: 2,
          triggerHandle: "manual_two",
          skipAi: true,
        }),
      }),
    );

    await wrapper.get(".run-now-toggle").trigger("click");
    await wrapper.get(".run-now-trigger").setValue("manual_two");
    await wrapper.get(".run-now-site").setValue("2");
    await wrapper.get(".run-now-submit").trigger("click");
    await flushPromises();

    expect(fetchMock).toHaveBeenNthCalledWith(
      2,
      "/admin/pipeline/7/run",
      expect.objectContaining({
        body: JSON.stringify({
          entryId: null,
          siteId: 2,
          triggerHandle: "manual_two",
        }),
      }),
    );
  });

  it("edits step-level runIf conditions, preserves them across modal saves, and flags broken refs", async () => {
    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 7,
        pipeline: {
          id: 7,
          name: "Conditional",
          enabled: true,
          triggers: [{ id: 1, handle: "manual", type: "manual", settings: {} }],
          steps: [
            {
              handle: "ai",
              type: "agent",
              settings: { prompt: "hi", runIf: "future_step.data.ok" },
            },
            { handle: "future_step", type: "transform", settings: { value: "x" } },
          ],
        },
      },
    });

    await wrapper.findAll(".node:not(.trigger)")[0].trigger("click");
    expect(wrapper.get(".inspector .problem").text()).toContain("Reads future_step");

    const input = wrapper.get(".run-if-input");
    (input.element as HTMLInputElement).value = "manual.type == 'manual'";
    await input.trigger("input");
    expect(wrapper.find(".inspector .problem").exists()).toBe(false);

    await wrapper.get(".configure-agent-step").trigger("click");
    await wrapper.get(".agent-modal-apply").trigger("click");
    expect((wrapper.get(".run-if-input").element as HTMLInputElement).value).toBe(
      "manual.type == 'manual'",
    );
  });

  it("serializes changedFields on entrySaved triggers and includes changedFields in Insert data", async () => {
    const putSpy = vi.spyOn(router, "put").mockImplementation(() => {});

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 7,
        saveUrl: "/admin/pipeline/7",
        pipeline: {
          id: 7,
          name: "Watch Fields",
          enabled: true,
          triggers: [
            { id: 1, handle: "entry_saved", type: "entrySaved", settings: { sections: [1] } },
          ],
          steps: [],
        },
      },
    });

    await wrapper.get(".node.trigger").trigger("click");
    const input = wrapper.get(".changed-fields-input");
    (input.element as HTMLInputElement).value = "title, summary";
    await input.trigger("input");

    await wrapper.get(".save-pipeline").trigger("click");

    expect(putSpy).toHaveBeenCalledWith(
      "/admin/pipeline/7",
      expect.objectContaining({
        triggers: [
          expect.objectContaining({
            settings: expect.objectContaining({ changedFields: ["title", "summary"] }),
          }),
        ],
      }),
      expect.any(Object),
    );
    putSpy.mockRestore();
  });

  it("allows saving assetSaved triggers and serializes selected volumes", async () => {
    const putSpy = vi.spyOn(router, "put").mockImplementation(() => {});

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 9,
        saveUrl: "/admin/pipeline/9",
        volumes: [
          { id: 1, name: "Uploads", handle: "uploads" },
          { id: 2, name: "Docs", handle: "docs" },
        ],
        pipeline: {
          id: 9,
          name: "Asset Alt Text",
          enabled: true,
          triggers: [
            { id: 3, handle: "asset_saved", type: "assetSaved", settings: { volumes: [1] } },
          ],
          steps: [],
        },
      },
    });

    expect(wrapper.get(".node.trigger .status").classes()).toContain("is-ok");
    expect(wrapper.get(".save-pipeline").attributes("disabled")).toBe("false");

    await wrapper.get(".node.trigger").trigger("click");
    const volumeCheckboxes = wrapper.findAll('.inspector input[type="checkbox"]');
    await volumeCheckboxes[2].trigger("change");

    await wrapper.get(".save-pipeline").trigger("click");

    expect(putSpy).toHaveBeenCalledWith(
      "/admin/pipeline/9",
      expect.objectContaining({
        triggers: [
          expect.objectContaining({
            type: "assetSaved",
            settings: { volumes: [1, 2] },
          }),
        ],
      }),
      expect.any(Object),
    );
    putSpy.mockRestore();
  });

  it("renders select, checkbox, number, and textarea fields for custom steps", async () => {
    const putSpy = vi.spyOn(router, "put").mockImplementation(() => {});

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 10,
        saveUrl: "/admin/pipeline/10",
        customSteps: [
          {
            type: "richCustom",
            label: "Rich Custom",
            fields: [
              {
                key: "mode",
                label: "Mode",
                type: "select",
                options: [
                  { value: "fast", label: "Fast" },
                  { value: "safe", label: "Safe" },
                ],
              },
              { key: "retries", label: "Retries", type: "number", optional: true },
              { key: "dryOnly", label: "Dry only", type: "checkbox" },
              { key: "notes", label: "Notes", type: "textarea", optional: true },
            ],
            outputs: ["ok"],
          },
        ],
        pipeline: {
          id: 10,
          name: "Rich Custom Flow",
          enabled: true,
          triggers: [{ id: 1, handle: "manual", type: "manual", settings: {} }],
          steps: [{ handle: "rich", type: "richCustom", settings: {} }],
        },
      },
    });

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");

    await wrapper.get(".node:not(.trigger)").trigger("click");

    const select = wrapper.get(".inspector select.native");
    await select.setValue("safe");

    const numberInput = wrapper.get('.inspector input[type="number"]');
    await numberInput.setValue("3");

    const switchEl = wrapper.get(".inspector craft-switch");
    Object.assign(switchEl.element, { checked: true });
    await switchEl.trigger("change");

    const textarea = wrapper.get(".inspector craft-textarea");
    Object.assign(textarea.element, { value: "Hello notes" });
    await textarea.trigger("input");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");

    await wrapper.get(".save-pipeline").trigger("click");

    expect(putSpy).toHaveBeenCalledWith(
      "/admin/pipeline/10",
      expect.objectContaining({
        steps: [
          expect.objectContaining({
            handle: "rich",
            type: "richCustom",
            settings: {
              mode: "safe",
              retries: 3,
              dryOnly: true,
              notes: "Hello notes",
            },
          }),
        ],
      }),
      expect.any(Object),
    );
    putSpy.mockRestore();
  });

  it("supports custom registered triggers with fields, handles, summary, outputs and save", async () => {
    const post = vi.spyOn(router, "post").mockImplementation(() => undefined);

    const wrapper = mount(Edit, {
      props: {
        ...props,
        saveUrl: "/admin/pipeline",
        customTriggers: [
          {
            type: "orderCompleted",
            label: "Order completed",
            icon: "cart-shopping",
            about: "Runs when an order is paid",
            defaultHandle: "order_completed",
            fields: [
              { key: "store", label: "Store", help: "Store handle." },
              {
                key: "status",
                label: "Status",
                type: "select",
                options: [
                  { value: "paid", label: "Paid" },
                  { value: "fulfilled", label: "Fulfilled" },
                ],
              },
              { key: "minTotal", label: "Min total", type: "number", optional: true },
              {
                key: "currency",
                label: "Currency",
                type: "select",
                optional: true,
                options: [
                  { value: "USD", label: "USD" },
                  { value: "EUR", label: "EUR" },
                ],
              },
              { key: "vipOnly", label: "VIP only", type: "checkbox" },
              { key: "notes", label: "Notes", type: "textarea", optional: true },
            ],
            outputs: ["orderId", "total"],
          },
        ],
      },
    });

    await wrapper.get(".trigger").trigger("click");
    await wrapper.get(".inspector select.native").setValue("orderCompleted");

    const triggerNode = wrapper.get(".trigger");

    expect(triggerNode.get("craft-icon").attributes("name")).toBe("cart-shopping");
    expect(triggerNode.get(".label").text()).toBe("Order completed");
    expect(triggerNode.get(".kind").text()).toBe("order_completed");
    expect(triggerNode.get(".about").text()).toBe("Runs when an order is paid");
    expect(triggerNode.get(".status").classes()).toContain("is-setup");
    expect(wrapper.get(".inspector h2").text()).toBe("Order completed");
    expect(wrapper.get(".inspector .head .about").text()).toBe("Runs when an order is paid");

    const fields = wrapper.findAll(".inspector .setting craft-field");

    expect(fields[0].attributes("help-text")).toBe("Store handle.");
    expect(fields[5].attributes("help-text")).toBeUndefined();

    const customSelects = wrapper.findAll(".inspector .setting select.native");

    expect((customSelects[1].element as HTMLSelectElement).value).toBe("");
    await customSelects[1].setValue("USD");
    expect((customSelects[1].element as HTMLSelectElement).value).toBe("USD");
    await customSelects[1].setValue("");
    expect((customSelects[1].element as HTMLSelectElement).value).toBe("");

    await enter(wrapper.get(".name"), "Order flow");
    expect(wrapper.get(".save-pipeline").attributes("disabled")).toBeDefined();

    await enter(wrapper.get(".inspector .setting craft-input"), "main");
    await customSelects[0].setValue("paid");

    const numberInput = wrapper.get('.inspector .setting input[type="number"]');

    await numberInput.setValue("150");
    await numberInput.setValue("");
    await numberInput.setValue("75");

    const switchEl = wrapper.get(".inspector .setting craft-switch");

    Object.assign(switchEl.element, { checked: true });
    await switchEl.trigger("change");

    const textareas = wrapper.findAll(".inspector .setting craft-textarea");

    Object.assign(textareas[0].element, { value: "Priority order" });
    await textareas[0].trigger("input");

    expect(triggerNode.get(".status").classes()).toContain("is-ok");
    expect(triggerNode.get(".about").text()).toBe("main · Paid");

    await addStep(wrapper, 0, "Transform");
    await wrapper.get(".open-editor").trigger("click");

    const tokens = wrapper.findAll(".editor-token").map((token) => token.text());

    expect(tokens).toContain("{{ order_completed.type }}");
    expect(tokens).toContain("{{ order_completed.time }}");
    expect(tokens).toContain("{{ order_completed.data.orderId }}");
    expect(tokens).toContain("{{ order_completed.data.total }}");

    await wrapper.get(".editor-input").setValue("{{ order_completed.data.orderId }}");
    await wrapper.get(".editor-apply").trigger("click");

    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      expect.objectContaining({
        name: "Order flow",
        triggers: [
          {
            id: null,
            handle: "order_completed",
            type: "orderCompleted",
            settings: {
              store: "main",
              status: "paid",
              minTotal: 75,
              vipOnly: true,
              notes: "Priority order",
            },
          },
        ],
      }),
      expect.any(Object),
    );
  });

  it("handles custom triggers with no fields, sanitized handles and auto-handle updates", async () => {
    const wrapper = mount(Edit, {
      props: {
        ...props,
        customTriggers: [
          {
            type: "3rdPartyEvent",
            label: "3rd-Party: Event",
            about: "Fires on 3rd-party webhook",
          },
          {
            type: "simpleHook",
            label: "Simple hook",
            fields: [],
          },
          {
            type: "needInput",
            label: "Need input",
            fields: [
              { key: "token", label: "Token" },
              { key: "flag", label: "Flag", type: "checkbox" },
            ],
          },
          {
            type: "loop",
            label: "Loop",
          },
          {
            type: "symbols",
            label: "!!!",
          },
        ],
      },
    });

    await wrapper.get(".trigger").trigger("click");
    await wrapper.get(".inspector select.native").setValue("3rdPartyEvent");

    expect(wrapper.get(".trigger .kind").text()).toBe("trigger_3rd_party_event");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-ok");
    expect(wrapper.get(".inspector .hint").text()).toBe("Fires on 3rd-party webhook");

    await wrapper.get(".inspector select.native").setValue("loop");
    expect(wrapper.get(".trigger .kind").text()).toBe("loop_trigger");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-ok");

    await wrapper.get(".inspector select.native").setValue("symbols");
    expect(wrapper.get(".trigger .kind").text()).toBe("trigger");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-ok");

    await wrapper.get(".inspector select.native").setValue("simpleHook");

    expect(wrapper.get(".trigger .kind").text()).toBe("simple_hook");
    expect(wrapper.get(".trigger .about").text()).toBe("Ready");
    expect(wrapper.get(".inspector .hint").text()).toBe("No additional settings for this trigger.");

    await wrapper.get(".add-trigger").trigger("click");
    await wrapper.get(".inspector select.native").setValue("simpleHook");
    expect(wrapper.findAll(".trigger .kind")[1].text()).toBe("simple_hook_2");

    await wrapper.get(".inspector select.native").setValue("needInput");
    expect(wrapper.findAll(".trigger .kind")[1].text()).toBe("need_input");
    expect(wrapper.findAll(".trigger .about")[1].text()).toBe("Needs setup");
    expect(wrapper.findAll(".trigger .status")[1].classes()).toContain("is-setup");

    const flagSwitch = wrapper.get(".inspector .setting craft-switch");

    Object.assign(flagSwitch.element, { checked: true });
    await flagSwitch.trigger("change");
    expect(wrapper.findAll(".trigger .about")[1].text()).toBe("Flag");

    const handleInputs = wrapper.findAll(".inspector craft-input");

    await enter(handleInputs[handleInputs.length - 1], "custom_handle");
    await wrapper.get(".inspector select.native").setValue("manual");
    expect(wrapper.findAll(".trigger .kind")[1].text()).toBe("custom_handle");
  });

  it("displays custom and unregistered trigger labels in RunPanel and preserves unregistered settings", async () => {
    const put = vi.spyOn(router, "put").mockImplementation(() => undefined);

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 15,
        saveUrl: "/admin/pipeline/15",
        dryRunUrl: "/admin/pipeline/15/dry-run",
        customTriggers: [
          {
            type: "orderCompleted",
            label: "Order completed",
            defaultHandle: "order_completed",
            fields: [
              { key: "sections", label: "Storefront", optional: true },
              { key: "time", label: "Window", optional: true },
            ],
          },
        ],
        pipeline: {
          id: 15,
          name: "Mixed triggers",
          enabled: true,
          triggers: [
            {
              id: 1,
              handle: "order_completed",
              type: "orderCompleted",
              settings: { sections: "retail-us" },
            },
            {
              id: 2,
              handle: "",
              type: "legacyWebhook",
              settings: { webhookKey: "abc-123", retries: 2, time: "30s" },
            },
          ],
          steps: [],
        },
      },
    });

    const triggerNodes = wrapper.findAll(".trigger");

    expect(triggerNodes[0].get(".label").text()).toBe("Order completed");
    expect(triggerNodes[0].get(".about").text()).toBe("retail-us");
    expect(triggerNodes[1].get(".label").text()).toBe("legacyWebhook");
    expect(triggerNodes[1].get("craft-icon").attributes("name")).toBe("bolt");
    expect(triggerNodes[1].get(".kind").text()).toBe("legacy_webhook");
    expect(triggerNodes[1].get(".about").text()).toBe("Custom trigger");
    expect(triggerNodes[1].get(".status").classes()).toContain("is-ok");

    await triggerNodes[1].trigger("click");
    expect((wrapper.get(".inspector select.native").element as HTMLSelectElement).value).toBe(
      "legacyWebhook",
    );
    expect(wrapper.get(".inspector .hint").text()).toContain("legacyWebhook");

    await wrapper.get(".dry-run-toggle").trigger("click");

    const runOptions = wrapper.findAll(".dry-run-trigger option").map((option) => option.text());

    expect(runOptions).toEqual([
      "Default (order_completed)",
      "Order completed (order_completed)",
      "legacyWebhook (legacy_webhook)",
    ]);

    await wrapper.get(".save-pipeline").trigger("click");

    expect(put).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline/15",
      expect.objectContaining({
        triggers: [
          {
            id: 1,
            handle: "order_completed",
            type: "orderCompleted",
            settings: {
              sections: "retail-us",
            },
          },
          {
            id: 2,
            handle: "legacy_webhook",
            type: "legacyWebhook",
            settings: {
              webhookKey: "abc-123",
              retries: 2,
              time: "30s",
            },
          },
        ],
      }),
      expect.any(Object),
    );

    await triggerNodes[0].trigger("click");
    await wrapper.get(".inspector select.native").setValue("entrySaved");
    expect(triggerNodes[0].get(".about").text()).toBe("Select a section");
    expect(triggerNodes[0].get(".status").classes()).toContain("is-setup");
  });

  it("configures userCreated and userSaved triggers with groups, changedFields, and user Twig tokens", async () => {
    const post = vi.spyOn(router, "post").mockImplementation(() => undefined);

    const wrapper = mount(Edit, {
      props: {
        ...props,
        saveUrl: "/admin/pipeline",
        userGroups: [
          { id: 1, name: "Editors", handle: "editors" },
          { id: 2, name: "Members", handle: "members" },
        ],
        userFields: [{ handle: "company", name: "Company", type: "Plain Text", kind: "text" }],
      },
    });

    await wrapper.get(".node.trigger").trigger("click");
    await wrapper.get(".inspector select.native").setValue("userCreated");

    expect(wrapper.get(".trigger .label").text()).toBe("User created");
    expect(wrapper.get(".trigger .kind").text()).toBe("user_created");
    expect(wrapper.get(".trigger .about").text()).toBe("All users");
    expect(wrapper.get(".trigger .status").classes()).toContain("is-ok");
    expect(wrapper.find(".inspector .changed-fields-input").exists()).toBe(false);

    await wrapper.get(".inspector select.native").setValue("userSaved");
    expect(wrapper.get(".trigger .label").text()).toBe("User saved");
    expect(wrapper.get(".trigger .kind").text()).toBe("user_saved");
    expect(wrapper.get(".trigger .about").text()).toBe("All users");

    const groupCheckboxes = wrapper.findAll('.inspector input[type="checkbox"]');
    await groupCheckboxes[1].trigger("change");
    expect(wrapper.get(".trigger .about").text()).toBe("Editors");

    await groupCheckboxes[0].trigger("change");
    expect(wrapper.get(".trigger .about").text()).toBe("All users");

    await groupCheckboxes[2].trigger("change");
    expect(wrapper.get(".trigger .about").text()).toBe("Members");

    const changedInput = wrapper.get(".inspector .changed-fields-input");
    (changedInput.element as HTMLInputElement).value = "fullName, company";
    await changedInput.trigger("input");

    await addStep(wrapper, 0, "Transform");
    await wrapper.get(".open-editor").trigger("click");
    const tokens = wrapper.findAll(".editor-token").map((token) => token.text());

    expect(tokens).toContain("{{ user_saved.data.user.fullName }}");
    expect(tokens).toContain("{{ user_saved.data.user.email }}");
    expect(tokens).toContain("{{ user_saved.data.user.company }}");
    expect(tokens).toContain("{{ user_saved.data.changedFields }}");

    await wrapper.get(".editor-input").setValue("{{ user_saved.data.user.fullName }}");
    await wrapper.get(".editor-apply").trigger("click");

    await wrapper.get(".add-trigger").trigger("click");
    await wrapper.get(".inspector select.native").setValue("userCreated");

    await enter(wrapper.get(".name"), "User sync");
    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      expect.objectContaining({
        name: "User sync",
        triggers: [
          expect.objectContaining({
            handle: "user_saved",
            type: "userSaved",
            settings: { groups: [2], changedFields: ["fullName", "company"] },
          }),
          expect.objectContaining({
            handle: "user_created",
            type: "userCreated",
            settings: {},
          }),
        ],
      }),
      expect.any(Object),
    );
  });

  it("configures Find users and Update user steps, enforces user ID requirement, and renders summaries", async () => {
    const post = vi.spyOn(router, "post").mockImplementation(() => undefined);

    const wrapper = mount(Edit, {
      props: {
        ...props,
        saveUrl: "/admin/pipeline",
        userGroups: [
          { id: 1, name: "Editors", handle: "editors" },
          { id: 2, name: "Members", handle: "members" },
        ],
        userFields: [{ handle: "company", name: "Company", type: "Plain Text", kind: "text" }],
      },
    });

    await addStep(wrapper, 0, "Find users");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("Not set");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("All groups");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("Any");

    await wrapper.get(".configure-find-users").trigger("click");
    await wrapper.get(".find-users-limit-input").setValue("15");
    await wrapper.get(".find-users-status-select").setValue("active");
    await wrapper.get(".find-users-admin-select").setValue("true");
    await wrapper.findAll(".find-users-modal .picker-list input")[0].trigger("change");
    await wrapper.get(".find-users-modal-apply").trigger("click");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("15");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("Editors");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("Admins only");

    await addStep(wrapper, 1, "Update user");
    expect(wrapper.findAll(".node:not(.trigger) .status")[1].classes()).toContain("is-setup");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("Not set");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("Keep current");

    await wrapper.get(".node.trigger").trigger("click");
    await wrapper.get(".inspector select.native").setValue("userCreated");

    await wrapper.findAll(".node:not(.trigger)")[1].trigger("click");
    expect(wrapper.findAll(".node:not(.trigger) .status")[1].classes()).toContain("is-ok");
    expect(wrapper.get(".inspector .entry-summary").text()).toContain("Triggering user");

    await wrapper.get(".configure-update-user").trigger("click");
    await wrapper.get(".update-user-fullname-input").setValue("{{ user_created.data.user.name }}");
    await wrapper.get(".update-user-status-select").setValue("unlock");
    await wrapper.get(".update-user-groups-mode").setValue("clear");
    await wrapper.get(".update-user-modal .tab-fields").trigger("click");
    await wrapper.get(".update-user-modal .mapping-control .mapping-input").setValue("Craft Co");
    await wrapper.get(".update-user-modal-apply").trigger("click");

    const summaryText = wrapper.get(".inspector .entry-summary").text();
    expect(summaryText).toContain("Full name");
    expect(summaryText).toContain("Remove all groups");
    expect(summaryText).toContain("Unlock");
    expect(summaryText).toContain("company");

    await addStep(wrapper, 2, "Transform");
    await wrapper.get(".open-editor").trigger("click");
    const tokens = wrapper.findAll(".editor-token").map((token) => token.text());
    expect(tokens).toContain("{{ find_users.data.users }}");
    expect(tokens).toContain("{{ find_users.data.ids }}");
    expect(tokens).toContain("{{ find_users.data.count }}");
    expect(tokens).toContain("{{ update_user.data.userId }}");
    expect(tokens).toContain("{{ update_user.data.groups }}");
    await wrapper.get(".editor-input").setValue("{{ update_user.data.userId }}");
    await wrapper.get(".editor-apply").trigger("click");

    await enter(wrapper.get(".name"), "User pipeline");
    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      expect.objectContaining({
        name: "User pipeline",
        steps: [
          expect.objectContaining({
            handle: "find_users",
            type: "findUsers",
            settings: { limit: 15, groups: [1], status: "active", admin: true },
          }),
          expect.objectContaining({
            handle: "update_user",
            type: "updateUser",
            settings: {
              fullName: "{{ user_created.data.user.name }}",
              groups: [],
              status: "unlock",
              fields: { company: "Craft Co" },
            },
          }),
          expect.objectContaining({
            handle: "transform",
            type: "transform",
            settings: { value: "{{ update_user.data.userId }}" },
          }),
        ],
      }),
      expect.any(Object),
    );
  });

  it("shows User ID dry-run input for user triggers and posts userId to dryRunUrl", async () => {
    const fetchMock = vi
      .spyOn(globalThis, "fetch")
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({ id: 20, status: "succeeded", dryRun: true, error: null, steps: [] }),
          { status: 200, headers: { "Content-Type": "application/json" } },
        ),
      )
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({ id: 21, status: "succeeded", dryRun: true, error: null, steps: [] }),
          { status: 200, headers: { "Content-Type": "application/json" } },
        ),
      );

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 20,
        dryRunUrl: "/admin/pipeline/20/dry-run",
        pipeline: {
          id: 20,
          name: "User dry run",
          enabled: true,
          triggers: [
            { id: 1, handle: "user_saved", type: "userSaved", settings: {} },
            { id: 2, handle: "entry_saved", type: "entrySaved", settings: { sections: [1] } },
          ],
          steps: [],
        },
      },
    });

    await wrapper.get(".dry-run-toggle").trigger("click");
    expect(wrapper.find(".dry-run-user-id").exists()).toBe(true);

    await wrapper.get(".dry-run-user-id").setValue("7");
    await wrapper.get(".run-dry-run").trigger("click");
    await flushPromises();

    expect(fetchMock).toHaveBeenNthCalledWith(
      1,
      "/admin/pipeline/20/dry-run",
      expect.objectContaining({
        body: JSON.stringify({ userId: 7 }),
      }),
    );

    await wrapper.get(".dry-run-trigger").setValue("entry_saved");
    expect(wrapper.find(".dry-run-user-id").exists()).toBe(false);

    await wrapper.get(".dry-run-trigger").setValue("user_saved");
    await wrapper.get(".dry-run-user-id").setValue("");
    await wrapper.get(".run-dry-run").trigger("click");
    await flushPromises();

    expect(fetchMock).toHaveBeenNthCalledWith(
      2,
      "/admin/pipeline/20/dry-run",
      expect.objectContaining({
        body: JSON.stringify({ userId: null, triggerHandle: "user_saved" }),
      }),
    );
  });

  it("configures Clear cache with allowlisted targets, custom tags, FieldEditorModal, and outputs", async () => {
    const post = vi.spyOn(router, "post").mockImplementation((_url, _data, options) => {
      options?.onStart?.();
      options?.onFinish?.();
    });

    const wrapper = mount(Edit, {
      props: {
        ...props,
        saveUrl: "/admin/pipeline",
      },
    });

    await enter(wrapper.get(".name"), "Cache flow");
    await addStep(wrapper, 0, "Clear cache");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");

    const checkboxes = wrapper.findAll('.clear-cache-targets input[type="checkbox"]');
    const targetValues = checkboxes.map((input) => input.attributes("value"));

    expect(targetValues).toEqual([
      "template",
      "graphql",
      "elements",
      "transformIndexes",
      "compiledTemplates",
      "compiledViews",
    ]);
    expect(targetValues).not.toContain("data");

    await checkboxes[0].trigger("change");
    await checkboxes[2].trigger("change");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");

    await checkboxes[0].trigger("change");
    await checkboxes[2].trigger("change");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");

    await wrapper.get(".setting .open-editor").trigger("click");
    await enter(wrapper.get(".editor-input"), "homepage, {{ manual.type }}");
    await wrapper.get(".editor-apply").trigger("click");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");

    await wrapper.get(".setting .open-editor").trigger("click");
    await enter(wrapper.get(".editor-input"), "   ");
    await wrapper.get(".editor-apply").trigger("click");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");

    await checkboxes[1].trigger("change");
    await enter(wrapper.get(".clear-cache-tags-input"), "products");

    await addStep(wrapper, 1, "Transform");
    await wrapper.get(".open-editor").trigger("click");
    const tokens = wrapper.findAll(".editor-token").map((token) => token.text());

    expect(tokens).toContain("{{ clear_cache.data.targets }}");
    expect(tokens).toContain("{{ clear_cache.data.tags }}");
    expect(tokens).toContain("{{ clear_cache.data.cleared }}");
    await enter(wrapper.get(".editor-input"), "{{ clear_cache.data.cleared }}");
    await wrapper.get(".editor-apply").trigger("click");

    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      expect.objectContaining({
        steps: [
          expect.objectContaining({
            handle: "clear_cache",
            type: "clearCache",
            settings: { targets: ["graphql"], tags: "products" },
          }),
          expect.objectContaining({
            handle: "transform",
            type: "transform",
            settings: { value: "{{ clear_cache.data.cleared }}" },
          }),
        ],
      }),
      expect.any(Object),
    );
  });

  it("loads saved Clear cache string targets and array tags while ignoring unsupported targets", async () => {
    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 30,
        saveUrl: "/admin/pipeline/30",
        pipeline: {
          id: 30,
          name: "Loaded cache",
          enabled: true,
          triggers: [{ id: 1, handle: "manual", type: "manual", settings: {} }],
          steps: [
            {
              handle: "clear_cache",
              type: "clearCache",
              settings: { targets: "template, data, compiledViews", tags: ["hero", "nav"] },
            },
          ],
        },
      },
    });

    await wrapper.get(".node:not(.trigger)").trigger("click");

    const checked = wrapper
      .findAll('.clear-cache-targets input[type="checkbox"]')
      .filter((input) => (input.element as HTMLInputElement).checked)
      .map((input) => input.attributes("value"));

    expect(checked).toEqual(["template", "compiledViews"]);
    expect((wrapper.get(".clear-cache-tags-input").element as HTMLTextAreaElement).value).toBe(
      "hero, nav",
    );

    await wrapper.get(".setting .open-editor").trigger("click");
    expect((wrapper.get(".editor-input").element as HTMLTextAreaElement).value).toBe("hero, nav");
    await wrapper.get(".editor-cancel").trigger("click");
  });

  it("configures Run pipeline with pipeline picker, trigger handles, Twig mode, input JSON, and self-call guard", async () => {
    const post = vi.spyOn(router, "post").mockImplementation((_url, _data, options) => {
      options?.onStart?.();
      options?.onFinish?.();
    });

    const pipelines = [
      {
        id: 10,
        uid: "uid-current",
        name: "Current Flow",
        enabled: true,
        manualTriggers: ["manual"],
      },
      {
        id: 11,
        uid: "uid-publish",
        name: "Publish Sync",
        enabled: true,
        manualTriggers: ["manual", "manual_2"],
      },
      {
        id: 12,
        uid: "uid-disabled",
        name: "Archive Hook",
        enabled: false,
        manualTriggers: [],
      },
    ];

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: null,
        saveUrl: "/admin/pipeline",
        pipelines,
      },
    });

    await enter(wrapper.get(".name"), "Orchestrator");
    await addStep(wrapper, 0, "Run pipeline");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");
    expect(wrapper.get(".inspector").text()).toContain("Select a target pipeline first.");

    const optionTexts = wrapper.findAll(".run-pipeline-select option").map((opt) => opt.text());

    expect(optionTexts).toContain("Publish Sync");
    expect(optionTexts).toContain("Archive Hook (disabled, no manual trigger)");

    await wrapper.get(".run-pipeline-select").setValue("12");
    expect(wrapper.get(".inspector").text()).toContain("Selected pipeline has no manual trigger.");

    await wrapper.get(".run-pipeline-select").setValue("11");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");
    await wrapper.get(".run-pipeline-trigger-select").setValue("manual_2");

    await wrapper.get(".run-pipeline-select").setValue("12");
    await wrapper.get(".run-pipeline-select").setValue("");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");

    await wrapper.get(".run-pipeline-select").setValue("11");
    await wrapper.get(".run-pipeline-trigger-select").setValue("manual_2");
    await enter(wrapper.get(".run-pipeline-entry-input"), "{{ manual.data.entry.id }}");
    await wrapper.get(".run-pipeline-site-select").setValue("2");
    await wrapper.get(".run-pipeline-site-select").setValue("");
    await wrapper.get(".run-pipeline-site-select").setValue("1");
    await enter(wrapper.get(".run-pipeline-input-json"), '{"source":"editor"}');

    await wrapper.get(".run-pipeline-mode-toggle").trigger("click");
    expect(wrapper.find(".run-pipeline-twig-input").exists()).toBe(true);
    await enter(wrapper.get(".run-pipeline-twig-input"), "{{ manual.type }}");
    await wrapper.get(".run-pipeline-mode-toggle").trigger("click");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");

    await wrapper.get(".run-pipeline-select").setValue("11");
    await wrapper.get(".run-pipeline-trigger-select").setValue("manual_2");

    await addStep(wrapper, 1, "Transform");
    await wrapper.get(".open-editor").trigger("click");
    const tokens = wrapper.findAll(".editor-token").map((token) => token.text());

    expect(tokens).toContain("{{ run_pipeline.data.pipelineId }}");
    expect(tokens).toContain("{{ run_pipeline.data.pipelineName }}");
    expect(tokens).toContain("{{ run_pipeline.data.triggerHandle }}");
    expect(tokens).toContain("{{ run_pipeline.data.runId }}");
    expect(tokens).toContain("{{ run_pipeline.data.status }}");
    expect(tokens).toContain("{{ run_pipeline.data.dispatched }}");
    await enter(wrapper.get(".editor-input"), "{{ run_pipeline.data.runId }}");
    await wrapper.get(".editor-apply").trigger("click");

    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      expect.objectContaining({
        steps: [
          expect.objectContaining({
            handle: "run_pipeline",
            type: "runPipeline",
            settings: {
              pipeline: 11,
              triggerHandle: "manual_2",
              entryId: "{{ manual.data.entry.id }}",
              siteId: 1,
              input: '{"source":"editor"}',
            },
          }),
          expect.objectContaining({
            handle: "transform",
            type: "transform",
            settings: { value: "{{ run_pipeline.data.runId }}" },
          }),
        ],
      }),
      expect.any(Object),
    );
  });

  it("blocks self-call on Run pipeline by ID or UID and supports saved UID, object input, and Twig siteId", async () => {
    const pipelines = [
      {
        id: 10,
        uid: "uid-current",
        name: "Current Flow",
        enabled: true,
        manualTriggers: ["manual"],
      },
      {
        id: 11,
        uid: "uid-child",
        name: "Child Flow",
        enabled: true,
        manualTriggers: ["manual"],
      },
    ];

    const wrapper = mount(Edit, {
      props: {
        ...props,
        id: 10,
        saveUrl: "/admin/pipeline/10",
        pipelines,
        pipeline: {
          id: 10,
          name: "Current Flow",
          enabled: true,
          triggers: [{ id: 1, handle: "manual", type: "manual", settings: {} }],
          steps: [
            {
              handle: "self_uid",
              type: "runPipeline",
              settings: { pipeline: "uid-current" },
            },
            {
              handle: "self_id",
              type: "runPipeline",
              settings: { pipeline: 10 },
            },
            {
              handle: "valid_child",
              type: "runPipeline",
              settings: {
                pipeline: "uid-child",
                siteId: "{{ manual.type }}",
                input: { foo: "bar" },
              },
            },
          ],
        },
      },
    });

    const nodes = wrapper.findAll(".node:not(.trigger)");

    expect(nodes[0].get(".status").classes()).toContain("is-error");
    expect(nodes[0].get(".status").attributes("title")).toBe("Self-call not allowed");
    expect(nodes[1].get(".status").classes()).toContain("is-error");
    expect(nodes[2].get(".status").classes()).toContain("is-ok");
    expect(wrapper.get(".save-pipeline").attributes("disabled")).toBeDefined();

    await nodes[0].trigger("click");
    expect(wrapper.get(".inspector .problem").text()).toContain("cannot run itself");

    const dropdownOptions = wrapper
      .findAll(".run-pipeline-select option")
      .map((option) => option.text());

    expect(dropdownOptions).not.toContain("Current Flow");

    await nodes[2].trigger("click");
    expect(wrapper.find(".run-pipeline-site-input").exists()).toBe(true);
    await enter(wrapper.get(".run-pipeline-site-input"), "{ manual.type }");
    expect(wrapper.find(".run-pipeline-site-input").exists()).toBe(true);
    await enter(wrapper.get(".run-pipeline-site-input"), "{{ manual.type }}");
    expect((wrapper.get(".run-pipeline-input-json").element as HTMLTextAreaElement).value).toBe(
      JSON.stringify({ foo: "bar" }, null, 2),
    );

    await wrapper.findAll(".setting .open-editor")[2].trigger("click");
    expect((wrapper.get(".editor-input").element as HTMLTextAreaElement).value).toBe(
      JSON.stringify({ foo: "bar" }, null, 2),
    );
    await wrapper.get(".editor-cancel").trigger("click");
  });

  it("configures Delay in duration and until modes, prevents placing Delay inside loops, and flags saved in-loop delays", async () => {
    const post = vi.spyOn(router, "post").mockImplementation((_url, _data, options) => {
      options?.onStart?.();
      options?.onFinish?.();
    });

    const wrapper = mount(Edit, {
      props: {
        ...props,
        saveUrl: "/admin/pipeline",
      },
    });

    await enter(wrapper.get(".name"), "Delayed flow");
    await addStep(wrapper, 0, "Delay");

    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");

    await enter(wrapper.get(".delay-amount-input"), "0");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");

    await enter(wrapper.get(".delay-amount-input"), "15");
    await wrapper.get(".delay-unit-select").setValue("minutes");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");

    await enter(wrapper.get(".delay-amount-input"), "{{ manual.type }}");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");

    await enter(wrapper.get(".delay-amount-input"), "");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");

    await wrapper.get(".setting .open-editor").trigger("click");
    await enter(wrapper.get(".editor-input"), "10");
    await wrapper.get(".editor-apply").trigger("click");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");

    await wrapper.get(".delay-mode-select").setValue("until");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");

    await enter(wrapper.get(".delay-until-input"), "2026-12-31T09:00:00Z");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-ok");

    await wrapper.get(".delay-mode-select").setValue("duration");
    expect(wrapper.get(".node:not(.trigger) .status").classes()).toContain("is-setup");
    await enter(wrapper.get(".delay-amount-input"), "5");
    await wrapper.get(".delay-unit-select").setValue("hours");

    await addStep(wrapper, 1, "Loop");
    await enter(wrapper.get(".setting craft-textarea"), "1..3");

    await wrapper.findAll(".add")[2].trigger("click");
    const insideOptions = wrapper.findAll(".option .option-label").map((el) => el.text());

    expect(insideOptions).not.toContain("Delay");
    expect(insideOptions).not.toContain("Loop");
    await wrapper.findAll(".add")[2].trigger("click");

    const nodes = () => wrapper.findAll(".node:not(.trigger)");

    await nodes()[0].trigger("click");
    const [, moveDown] = wrapper.findAll(".move craft-button");

    expect(moveDown.attributes("disabled")).toBeDefined();

    await nodes()[0].trigger("dragstart");
    await wrapper.findAll(".connector")[2].trigger("dragover");
    expect(wrapper.find(".connector.drop").exists()).toBe(false);
    await wrapper.findAll(".connector")[2].trigger("drop");
    expect(labels(wrapper)).toEqual(["Delay", "Loop start", "Loop end"]);

    await addStep(wrapper, 3, "Transform");
    await wrapper.get(".open-editor").trigger("click");
    const tokens = wrapper.findAll(".editor-token").map((token) => token.text());

    expect(tokens).toContain("{{ delay.data.seconds }}");
    expect(tokens).toContain("{{ delay.data.resumeAt }}");
    expect(tokens).toContain("{{ delay.data.delayed }}");
    expect(tokens).toContain("{{ delay.data.resumedAt }}");
    expect(tokens).toContain("{{ delay.data.note }}");
    await enter(wrapper.get(".editor-input"), "{{ delay.data.resumeAt }}");
    await wrapper.get(".editor-apply").trigger("click");

    await wrapper.get(".save-pipeline").trigger("click");

    expect(post).toHaveBeenCalledExactlyOnceWith(
      "/admin/pipeline",
      expect.objectContaining({
        steps: [
          expect.objectContaining({
            handle: "delay",
            type: "delay",
            settings: { amount: 5, unit: "hours" },
          }),
          expect.objectContaining({ handle: "loop_start", type: "loopStart" }),
          expect.objectContaining({ handle: "loop_end", type: "loopEnd" }),
          expect.objectContaining({
            handle: "transform",
            type: "transform",
            settings: { value: "{{ delay.data.resumeAt }}" },
          }),
        ],
      }),
      expect.any(Object),
    );

    const savedWithInLoopDelay = mount(Edit, {
      props: {
        ...props,
        id: 40,
        saveUrl: "/admin/pipeline/40",
        pipeline: {
          id: 40,
          name: "Bad delay loop",
          enabled: true,
          triggers: [{ id: 1, handle: "manual", type: "manual", settings: {} }],
          steps: [
            { handle: "loop_start", type: "loopStart", settings: { items: "1..3" } },
            { handle: "delay", type: "delay", settings: { until: "2026-12-31T09:00:00Z" } },
            { handle: "loop_end", type: "loopEnd", settings: {} },
          ],
        },
      },
    });

    const delayNode = savedWithInLoopDelay.findAll(".node:not(.trigger)")[1];

    expect(delayNode.get(".status").classes()).toContain("is-error");
    expect(delayNode.get(".status").attributes("title")).toBe("Delay not allowed in loop");
    expect(savedWithInLoopDelay.get(".save-pipeline").attributes("disabled")).toBeDefined();

    await delayNode.trigger("click");
    expect(savedWithInLoopDelay.get(".inspector .problem").text()).toContain(
      "Delay steps are not supported inside loops.",
    );
    expect(savedWithInLoopDelay.find(".delay-until-input").exists()).toBe(true);
  });
});
