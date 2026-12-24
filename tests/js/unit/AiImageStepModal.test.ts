import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import AiImageStepModal from "../../../resources/js/components/AiImageStepModal.vue";
import type { AiConfigOptions } from "../../../resources/js/components/AgentStepModal.vue";
import type { DataGroup, Option } from "../../../resources/js/components/EntryStepModal.vue";

const aiImage: AiConfigOptions = {
  defaultProvider: "openai",
  defaultModel: "gpt-image-1",
  providers: [
    {
      handle: "openai",
      driver: "openai",
      missingKey: false,
      models: [{ value: "gpt-image-1", hint: "Default" }],
    },
    {
      handle: "gemini-img",
      driver: "gemini",
      missingKey: true,
      models: [{ value: "imagen-3", hint: "Default" }],
    },
  ],
};

const volumes: Option[] = [
  { id: 1, name: "Uploads", handle: "uploads" },
  { id: 2, name: "Generated", handle: "generated" },
];

const dataGroups: DataGroup[] = [
  { label: "Entry", paths: ["entry.title", "entry.slug"] },
  { label: "Trigger", paths: ["trigger.type"] },
];

describe("AiImageStepModal", () => {
  it("configures prompt, asset volume/folder/filename/format, and image model", async () => {
    const wrapper = mount(AiImageStepModal, {
      props: {
        open: false,
        handle: "hero_image",
        settings: {},
        ai: aiImage,
        volumes,
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    await wrapper.get(".ai-image-prompt-input").setValue("Hero banner for ");
    await wrapper.findAll(".ai-image-prompt-token")[0].trigger("click");
    expect((wrapper.get(".ai-image-prompt-input").element as HTMLTextAreaElement).value).toBe(
      "Hero banner for {{ entry.title }}",
    );

    await wrapper.get(".ai-image-size-select").setValue("3:2");
    await wrapper.get(".ai-image-quality-select").setValue("high");

    const tabs = wrapper.findAll(".modal-tab");

    await tabs[1].trigger("click");
    await wrapper.get(".ai-image-volume-select").setValue("generated");

    await wrapper.get(".ai-image-folder-input").trigger("focus");
    await wrapper.get(".ai-image-folder-input").setValue("posts/");
    await wrapper.findAll(".ai-image-asset-token")[1].trigger("click");
    expect((wrapper.get(".ai-image-folder-input").element as HTMLInputElement).value).toBe(
      "posts/{{ entry.slug }}",
    );

    await wrapper.get(".ai-image-filename-input").trigger("focus");
    await wrapper.get(".ai-image-filename-input").setValue("hero-");
    await wrapper.findAll(".ai-image-asset-token")[1].trigger("click");
    expect((wrapper.get(".ai-image-filename-input").element as HTMLInputElement).value).toBe(
      "hero-{{ entry.slug }}",
    );

    await wrapper.get(".ai-image-format-select").setValue("webp");

    await tabs[2].trigger("click");
    expect(wrapper.findAll(".ai-image-provider-select option").map((o) => o.text())).toEqual([
      "Use Craft default (openai)",
      "openai",
      "gemini-img (gemini · No API key)",
    ]);

    await wrapper.get(".ai-image-provider-select").setValue("gemini-img");
    expect(wrapper.get(".warning-note").text()).toContain("no API key");

    await wrapper.get(".ai-image-model-input").trigger("focus");
    await wrapper.get(".model-suggestion").trigger("click");
    expect((wrapper.get(".ai-image-model-input").element as HTMLInputElement).value).toBe(
      "imagen-3",
    );

    await wrapper.get(".ai-image-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      prompt: "Hero banner for {{ entry.title }}",
      size: "3:2",
      quality: "high",
      volume: "generated",
      folder: "posts/{{ entry.slug }}",
      filename: "hero-{{ entry.slug }}",
      filenameFormat: "webp",
      provider: "gemini-img",
      model: "imagen-3",
    });
  });

  it("loads saved numeric volume IDs and omits empty optional fields on apply", async () => {
    const wrapper = mount(AiImageStepModal, {
      props: {
        open: false,
        handle: "ai_image",
        settings: {
          prompt: "Simple icon",
          volume: 2,
          folder: "icons",
          filename: "icon",
          filenameFormat: "png",
        },
        ai: aiImage,
        volumes,
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    const tabs = wrapper.findAll(".modal-tab");

    await tabs[1].trigger("click");
    expect((wrapper.get(".ai-image-volume-select").element as HTMLSelectElement).value).toBe(
      "generated",
    );

    await wrapper.get(".ai-image-folder-input").setValue("");
    await wrapper.get(".ai-image-filename-input").setValue("");
    await wrapper.get(".ai-image-format-select").setValue("");
    await wrapper.get(".ai-image-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      prompt: "Simple icon",
      volume: "generated",
    });
  });

  it("filters models, preserves unknown saved volume and provider, shows empty hints, and cancels", async () => {
    const wrapper = mount(AiImageStepModal, {
      props: {
        open: false,
        handle: "ai_image",
        settings: {
          prompt: "Poster",
          volume: "legacy-vol",
          provider: "custom-provider",
          model: "custom-v1",
        },
        ai: {
          defaultProvider: null,
          defaultModel: null,
          providers: [],
        },
        volumes: [],
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    const tabs = wrapper.findAll(".modal-tab");

    await tabs[1].trigger("click");
    expect((wrapper.get(".ai-image-volume-select").element as HTMLSelectElement).value).toBe(
      "legacy-vol",
    );
    expect(wrapper.text()).toContain("No asset volumes found");

    await tabs[2].trigger("click");
    expect((wrapper.get(".ai-image-provider-select").element as HTMLSelectElement).value).toBe(
      "custom-provider",
    );
    expect(wrapper.text()).toContain("No image AI providers found");

    await wrapper.get(".combobox-toggle").trigger("click");
    expect(wrapper.get(".dropdown-empty").text()).toContain("No preset models");

    await wrapper.get(".model-clear").trigger("click");
    expect((wrapper.get(".ai-image-model-input").element as HTMLInputElement).value).toBe("");

    await wrapper.setProps({ ai: aiImage });
    await wrapper.get(".ai-image-provider-select").setValue("");
    await wrapper.get(".ai-image-model-input").trigger("focus");
    await wrapper.get(".ai-image-model-input").setValue("gpt");
    expect(wrapper.findAll(".model-suggestion")).toHaveLength(1);

    await wrapper.get(".ai-image-model-input").trigger("keydown.esc");
    expect(wrapper.find(".dropdown-panel").exists()).toBe(false);

    await wrapper.get(".ai-image-modal-cancel").trigger("click");
    expect(wrapper.emitted("close")).toHaveLength(1);
  });
});
