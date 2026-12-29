import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import AgentStepModal from "../../../resources/js/components/AgentStepModal.vue";
import type { AiConfigOptions } from "../../../resources/js/components/AgentStepModal.vue";
import type { DataGroup } from "../../../resources/js/components/EntryStepModal.vue";

const ai: AiConfigOptions = {
  defaultProvider: "openai",
  defaultModel: "gpt-4o",
  providers: [
    {
      handle: "openai",
      driver: "openai",
      missingKey: false,
      models: [
        { value: "gpt-4o", hint: "Default, Smartest" },
        { value: "gpt-4o-mini", hint: "Cheapest" },
      ],
    },
    {
      handle: "custom-claude",
      driver: "anthropic",
      missingKey: true,
      models: [{ value: "claude-sonnet", hint: "Default" }],
    },
  ],
};

const dataGroups: DataGroup[] = [
  { label: "Entry", paths: ["entry.title"] },
  { label: "Trigger", paths: ["trigger.type"] },
];

describe("AgentStepModal", () => {
  it("edits prompt and instructions with token insertion, provider/model selection, and structured JSON schema", async () => {
    const wrapper = mount(AgentStepModal, {
      props: {
        open: false,
        handle: "summarize",
        settings: {},
        ai,
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    await wrapper.get(".agent-prompt-input").trigger("focus");
    await wrapper.get(".agent-prompt-input").setValue("Summarize: ");
    await wrapper.findAll(".agent-data-token")[0].trigger("click");
    expect((wrapper.get(".agent-prompt-input").element as HTMLTextAreaElement).value).toBe(
      "Summarize: {{ entry.title }}",
    );

    await wrapper.get(".agent-instructions-input").trigger("focus");
    await wrapper.get(".agent-instructions-input").setValue("Mode: ");
    await wrapper.findAll(".agent-data-token")[1].trigger("click");
    expect((wrapper.get(".agent-instructions-input").element as HTMLTextAreaElement).value).toBe(
      "Mode: {{ trigger.type }}",
    );

    const tabs = wrapper.findAll(".modal-tab");

    await tabs[1].trigger("click");
    expect(wrapper.findAll(".agent-provider-select option").map((o) => o.text())).toEqual([
      "Use Craft default (openai)",
      "openai",
      "custom-claude (anthropic · No API key)",
    ]);

    await wrapper.get(".agent-provider-select").setValue("custom-claude");
    expect(wrapper.get(".warning-note").text()).toContain("no API key");

    await wrapper.get(".agent-model-input").trigger("focus");
    await wrapper.get(".model-suggestion").trigger("click");
    expect((wrapper.get(".agent-model-input").element as HTMLInputElement).value).toBe(
      "claude-sonnet",
    );

    await wrapper.get(".combobox-toggle").trigger("click");
    await wrapper.get(".model-clear").trigger("click");
    expect((wrapper.get(".agent-model-input").element as HTMLInputElement).value).toBe("");

    await wrapper.get(".agent-model-input").setValue("claude-opus-custom");

    await tabs[2].trigger("click");
    await wrapper.get(".format-json-btn").trigger("click");

    await wrapper.get(".agent-schema-input").setValue("{ bad json");
    expect(wrapper.get(".schema-error").text()).toContain("Invalid JSON");
    expect(wrapper.get(".agent-modal-apply").attributes("disabled")).toBeDefined();

    await wrapper.get(".agent-schema-input").setValue("[]");
    expect(wrapper.get(".schema-error").text()).toContain("JSON object");

    await wrapper.get(".insert-example-schema").trigger("click");
    expect(wrapper.find(".schema-error").exists()).toBe(false);

    await wrapper.get(".agent-modal-apply").trigger("click");

    const applied = wrapper.emitted("apply")?.[0]?.[0] as Record<string, unknown>;

    expect(applied).toMatchObject({
      prompt: "Summarize: {{ entry.title }}",
      instructions: "Mode: {{ trigger.type }}",
      provider: "custom-claude",
      model: "claude-opus-custom",
      outputFormat: "json",
      schema: expect.objectContaining({
        type: "object",
        properties: expect.any(Object),
      }),
    });

    const appliedSchema = applied.schema as { properties: Record<string, unknown> };

    expect(Object.keys(appliedSchema.properties).length).toBeGreaterThan(0);
  });

  it("loads existing schema JSON, supports switching back to text, and emits close on cancel", async () => {
    const wrapper = mount(AgentStepModal, {
      props: {
        open: false,
        handle: "classify",
        settings: {
          prompt: "Classify",
          provider: "openai",
          model: "gpt-4o-mini",
          schema: {
            category: { type: "string", enum: ["news", "guide"], minLength: 2 },
          },
        },
        ai: { defaultProvider: null, defaultModel: null, providers: [] },
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    const tabs = wrapper.findAll(".modal-tab");

    await tabs[2].trigger("click");
    expect(wrapper.get(".format-json-btn").classes()).toContain("active");
    expect((wrapper.get(".agent-schema-input").element as HTMLTextAreaElement).value).toContain(
      '"category"',
    );

    await wrapper.get(".agent-modal-apply").trigger("click");
    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      prompt: "Classify",
      provider: "openai",
      model: "gpt-4o-mini",
      outputFormat: "json",
      schema: {
        category: { type: "string", enum: ["news", "guide"], minLength: 2 },
      },
    });

    await wrapper.get(".format-text-btn").trigger("click");
    await wrapper.get(".agent-modal-apply").trigger("click");
    expect(wrapper.emitted("apply")?.[1]?.[0]).toEqual({
      prompt: "Classify",
      provider: "openai",
      model: "gpt-4o-mini",
    });

    await wrapper.get(".agent-modal-cancel").trigger("click");
    expect(wrapper.emitted("close")).toHaveLength(1);
  });

  it("inserts data tokens into attachments and emits attachments when set", async () => {
    const wrapper = mount(AgentStepModal, {
      props: {
        open: true,
        settings: { prompt: "Describe image" },
        ai,
        dataGroups: [{ label: "Trigger (asset_saved)", paths: ["asset_saved.data.asset.id"] }],
      },
    });

    await wrapper.get(".agent-attachments-input").trigger("focus");
    await wrapper.get(".agent-data-token").trigger("click");
    await wrapper.get(".agent-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      prompt: "Describe image",
      attachments: "{{ asset_saved.data.asset.id }}",
    });
  });
});
