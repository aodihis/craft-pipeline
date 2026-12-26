import { mount } from "@vue/test-utils";
import type { VueWrapper } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import EntryStepModal from "../../../resources/js/components/EntryStepModal.vue";
import type {
  DataGroup,
  EntryTypeOption,
  Option,
  SectionOption,
} from "../../../resources/js/components/EntryStepModal.vue";

const sections: SectionOption[] = [
  { id: 1, name: "Blog", handle: "blog", entryTypeIds: [10] },
  { id: 2, name: "News", handle: "news", entryTypeIds: [11] },
];

const entryTypes: EntryTypeOption[] = [
  {
    id: 10,
    name: "Rich Article",
    handle: "richArticle",
    hasTitleField: true,
    fields: [
      { handle: "summary", name: "Summary", type: "Plain Text", kind: "text" },
      { handle: "rating", name: "Rating", type: "Number", kind: "number" },
      { handle: "body", name: "Body", type: "CKEditor", kind: "richtext" },
      { handle: "featured", name: "Featured", type: "Lightswitch", kind: "lightswitch" },
      {
        handle: "category",
        name: "Category",
        type: "Dropdown",
        kind: "select",
        options: [
          { label: "News", value: "news" },
          { label: "Guide", value: "guide" },
        ],
      },
      {
        handle: "tags",
        name: "Tags",
        type: "Checkboxes",
        kind: "multiSelect",
        options: [
          { label: "Craft", value: "craft" },
          { label: "Vue", value: "vue" },
        ],
      },
      { handle: "hero", name: "Hero", type: "Assets", kind: "relation", relationType: "assets" },
      { handle: "cta", name: "CTA", type: "Link", kind: "link" },
      {
        handle: "specs",
        name: "Specs",
        type: "Table",
        kind: "table",
        columns: [
          { handle: "key", heading: "Key" },
          { handle: "val", heading: "Value" },
        ],
      },
      {
        handle: "blocks",
        name: "Blocks",
        type: "Matrix",
        kind: "matrix",
        entryTypes: [
          {
            handle: "textBlock",
            name: "Text Block",
            hasTitleField: true,
            fields: [
              { handle: "copy", name: "Copy", type: "Plain Text", kind: "multiline" },
              { handle: "highlight", name: "Highlight", type: "Lightswitch", kind: "lightswitch" },
              {
                handle: "tone",
                name: "Tone",
                type: "Dropdown",
                kind: "select",
                options: [{ label: "Warm", value: "warm" }],
              },
              { handle: "caption", name: "Caption", type: "Plain Text", kind: "text" },
            ],
          },
        ],
      },
    ],
  },
  { id: 11, name: "Empty", handle: "empty", hasTitleField: false, fields: [] },
];

const authors: Option[] = [{ id: 5, name: "Ada Lovelace", handle: "ada" }];
const dataGroups: DataGroup[] = [{ label: "Trigger", paths: ["trigger.type"] }];

/**
 * Finds a field mapping button in the sidebar by its Craft field handle.
 */
function mapField(wrapper: VueWrapper, handle: string) {
  const match = wrapper
    .findAll(".mapping-item")
    .find((node) => node.get(".mapping-item-meta").text().startsWith(`${handle} ·`));

  if (!match) {
    throw new Error(`Missing mapping item for handle "${handle}"`);
  }

  return match;
}

describe("EntryStepModal", () => {
  it("configures Create entry across Setup and Fields tabs and emits all mapped field types", async () => {
    const wrapper = mount(EntryStepModal, {
      props: {
        open: false,
        stepType: "createEntry",
        settings: {},
        sections,
        entryTypes,
        authors,
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    expect(wrapper.get(".tab-fields").attributes("disabled")).toBeDefined();

    await wrapper.get(".section-search").setValue("bl");
    expect(wrapper.findAll('input[name="entry-step-section"]')).toHaveLength(1);
    await wrapper.get(".section-search").setValue("");
    await wrapper.findAll('input[name="entry-step-section"]')[0].trigger("change");

    await wrapper.get(".entry-type-search").setValue("rich");
    expect(wrapper.findAll('input[name="entry-step-type"]')).toHaveLength(1);
    await wrapper.findAll('input[name="entry-step-type"]')[0].trigger("change");

    await wrapper.get(".author-trigger").trigger("click");
    await wrapper.get(".author-search").setValue("ada");
    await wrapper.findAll(".dropdown-option")[1].trigger("click");
    await wrapper.get(".entry-save-mode").setValue("live");
    await wrapper.get(".entry-status-mode").setValue("disabled");

    await wrapper.get(".goto-fields").trigger("click");

    await wrapper.get(".entry-title-input").setValue("New {{ trigger.type }}");
    await wrapper.get(".mapping-control .mapping-input").setValue("Hello ");
    expect(wrapper.get(".mapping-token").text()).toBe("{{ trigger.type }}");
    await wrapper.get(".mapping-token").trigger("click");

    await mapField(wrapper, "rating").trigger("click");
    expect(wrapper.get(".mapping-control .mapping-input").attributes("type")).toBe("number");
    await wrapper.get(".mapping-control .mapping-input").setValue("5");

    await mapField(wrapper, "body").trigger("click");
    await wrapper.get(".mapping-textarea").setValue("<p>{{ trigger.type }}</p>");

    await mapField(wrapper, "featured").trigger("click");
    await wrapper.get('.mapping-control input[type="checkbox"]').setValue(true);

    await mapField(wrapper, "category").trigger("click");
    await wrapper.get(".mapping-select").setValue("guide");

    await mapField(wrapper, "tags").trigger("click");
    await wrapper.findAll('.mapping-control input[type="checkbox"]')[0].trigger("change");
    await wrapper.findAll('.mapping-control input[type="checkbox"]')[1].trigger("change");

    await mapField(wrapper, "hero").trigger("click");
    await wrapper.get(".mapping-control .mapping-input").setValue("12, 34");

    await mapField(wrapper, "cta").trigger("click");
    const linkInputs = wrapper.findAll(".mapping-control .mapping-input");
    await linkInputs[0].setValue("https://example.com");
    await linkInputs[1].setValue("Visit");

    await mapField(wrapper, "specs").trigger("click");
    await wrapper.get(".add-table-row").trigger("click");
    const tableInputs = wrapper.findAll(".mapping-control .mapping-input");
    await tableInputs[0].setValue("Key 1");
    await tableInputs[1].setValue("Val 1");

    await mapField(wrapper, "blocks").trigger("click");
    await wrapper.get(".add-matrix-block").trigger("click");
    const blockInputs = wrapper.findAll(".mapping-card .mapping-input");
    await blockInputs[0].setValue("Block Title");
    await blockInputs[1].setValue("Caption text");
    await wrapper.get(".mapping-card .mapping-select").setValue("warm");
    await wrapper.get(".mapping-card .mapping-textarea").setValue("Block Copy");
    await wrapper.get('.mapping-card input[type="checkbox"]').setValue(true);
    expect(wrapper.get(".mapping-data .mapping-hint").text()).toContain("Copy or type");
    await wrapper.get(".mapping-token").trigger("click");

    await wrapper.get(".entry-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      section: 1,
      entryType: 10,
      authorId: 5,
      publish: true,
      enabled: false,
      title: "New {{ trigger.type }}",
      fields: {
        summary: "Hello {{ trigger.type }}",
        rating: "5",
        body: "<p>{{ trigger.type }}</p>",
        featured: true,
        category: "guide",
        tags: ["craft", "vue"],
        hero: "12, 34",
        cta: { type: "url", value: "https://example.com", label: "Visit" },
        specs: [{ key: "Key 1", val: "Val 1" }],
        blocks: [
          {
            type: "textBlock",
            title: "Block Title",
            fields: {
              copy: "Block Copy",
              highlight: true,
              tone: "warm",
              caption: "Caption text",
            },
          },
        ],
      },
    });
  });

  it("supports Update entry filter, Twig toggle, clearing, removing rows/blocks, and switching sections", async () => {
    const wrapper = mount(EntryStepModal, {
      props: {
        open: false,
        stepType: "updateEntry",
        settings: {
          entry: "{{ entry.id }}",
          section: "blog",
          entryType: "richArticle",
          enabled: true,
          fields: { category: "{{ trigger.type }}" },
        },
        sections,
        entryTypes,
        authors,
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    expect((wrapper.get(".entry-id-input").element as HTMLInputElement).value).toBe(
      "{{ entry.id }}",
    );
    await wrapper.get(".tab-fields").trigger("click");

    await wrapper.get(".mapping-search").setValue("zzz");
    expect(wrapper.text()).toContain("No fields match.");
    await wrapper.get(".mapping-search").setValue("cat");
    await mapField(wrapper, "category").trigger("click");
    expect((wrapper.get(".mapping-textarea").element as HTMLTextAreaElement).value).toBe(
      "{{ trigger.type }}",
    );

    await wrapper.get(".clear-mapped-field").trigger("click");
    await wrapper.get(".mapping-search").setValue("");

    await mapField(wrapper, "featured").trigger("click");
    await wrapper.get('.twig-toggle input[type="checkbox"]').setValue(true);
    await wrapper.get(".mapping-textarea").setValue("{{ trigger.type == 'manual' }}");
    await wrapper.get('.twig-toggle input[type="checkbox"]').setValue(false);

    await mapField(wrapper, "tags").trigger("click");
    await wrapper.findAll('.mapping-control input[type="checkbox"]')[0].trigger("change");
    await wrapper.findAll('.mapping-control input[type="checkbox"]')[0].trigger("change");

    await mapField(wrapper, "cta").trigger("click");
    await wrapper.findAll(".mapping-control .mapping-input")[0].setValue("https://example.com");
    await wrapper.findAll(".mapping-control .mapping-input")[0].setValue("");

    await mapField(wrapper, "specs").trigger("click");
    await wrapper.get(".add-table-row").trigger("click");
    await wrapper.get(".add-table-row").trigger("click");
    await wrapper.get(".mapping-remove").trigger("click");
    await wrapper.get(".mapping-remove").trigger("click");

    await mapField(wrapper, "blocks").trigger("click");
    await wrapper.get(".add-matrix-block").trigger("click");
    const nestedInputs = wrapper.findAll(".mapping-card .mapping-input");
    await nestedInputs[0].setValue("Draft Block");
    await nestedInputs[1].setValue("Temp");
    await nestedInputs[1].setValue("");
    await wrapper.get(".entry-modal-apply").trigger("click");
    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      entry: "{{ entry.id }}",
      section: 1,
      entryType: 10,
      enabled: true,
      fields: {
        blocks: [{ type: "textBlock", title: "Draft Block", fields: {} }],
      },
    });

    await wrapper.get(".add-matrix-block").trigger("click");
    await wrapper.get(".mapping-remove").trigger("click");
    await wrapper.get(".mapping-remove").trigger("click");

    await wrapper.get(".entry-modal-apply").trigger("click");
    expect(wrapper.emitted("apply")?.[1]?.[0]).toEqual({
      entry: "{{ entry.id }}",
      section: 1,
      entryType: 10,
      enabled: true,
    });

    await wrapper.get(".tab-setup").trigger("click");
    await wrapper.findAll('input[name="entry-step-section"]')[1].trigger("change");
    await wrapper.findAll('input[name="entry-step-type"]')[0].trigger("change");
    await wrapper.get(".tab-fields").trigger("click");
    expect(wrapper.text()).toContain("no custom fields");

    await wrapper.get(".entry-modal-apply").trigger("click");
    expect(wrapper.emitted("apply")?.[2]?.[0]).toEqual({
      entry: "{{ entry.id }}",
      section: 2,
      entryType: 11,
      enabled: true,
    });

    await wrapper.get(".entry-modal-cancel").trigger("click");
    await wrapper.get(".entry-step-modal").trigger("craft-hide");
    expect(wrapper.emitted("close")).toHaveLength(2);
  });

  it("allows clearing the author to None and omits authorId on Create entry", async () => {
    const wrapper = mount(EntryStepModal, {
      props: {
        open: false,
        stepType: "createEntry",
        settings: { section: 1, entryType: 10, authorId: 5, title: "Hello" },
        sections,
        entryTypes,
        authors,
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });
    expect(wrapper.get(".author-trigger").text()).toBe("Ada Lovelace");

    await wrapper.get(".author-trigger").trigger("click");
    await wrapper.findAll(".dropdown-option")[0].trigger("click");

    expect(wrapper.get(".author-trigger").text()).toBe("None");

    await wrapper.get(".entry-modal-apply").trigger("click");

    const emitted = wrapper.emitted("apply")?.[0]?.[0] as Record<string, unknown>;
    expect(emitted).toEqual({
      section: 1,
      entryType: 10,
      title: "Hello",
    });
    expect(emitted).not.toHaveProperty("authorId");
  });

  it("excludes Single sections for createEntry, allows them for updateEntry, and marks missing inputs", async () => {
    const mixedSections = [
      { id: 1, name: "Blog", handle: "blog", type: "channel" as const, entryTypeIds: [10] },
      { id: 2, name: "Homepage", handle: "homepage", type: "single" as const, entryTypeIds: [20] },
    ];

    const mixedEntryTypes = [
      { id: 10, name: "Post", handle: "post", hasTitleField: true, fields: [] },
      { id: 20, name: "Home", handle: "home", hasTitleField: true, fields: [] },
    ];

    const createWrapper = mount(EntryStepModal, {
      props: {
        open: true,
        stepType: "createEntry",
        settings: {},
        sections: mixedSections,
        entryTypes: mixedEntryTypes,
        authors,
        dataGroups,
      },
    });

    expect(createWrapper.findAll(".picker-row").map((node) => node.text())).toEqual(["Blog"]);
    expect(createWrapper.get(".picker-list").classes()).toContain("is-missing");

    await createWrapper.get('input[name="entry-step-section"]').setValue(true);
    await createWrapper.get('input[name="entry-step-type"]').setValue(true);
    await createWrapper.get(".goto-fields").trigger("click");

    expect(createWrapper.get(".entry-title-input").classes()).toContain("is-missing");
    await createWrapper.get(".entry-title-input").setValue("New Post");
    expect(createWrapper.get(".entry-title-input").classes()).not.toContain("is-missing");

    const updateWrapper = mount(EntryStepModal, {
      props: {
        open: true,
        stepType: "updateEntry",
        settings: {},
        sections: mixedSections,
        entryTypes: mixedEntryTypes,
        authors,
        dataGroups,
      },
    });

    expect(updateWrapper.findAll(".picker-row").map((node) => node.text())).toEqual([
      "Blog",
      "Homepage",
    ]);
    expect(updateWrapper.get(".entry-id-input").classes()).toContain("is-missing");
  });

  it("omits hidden title when switching to an entry type without title field and preserves non-Twig value when toggling Twig mode", async () => {
    const types = [
      {
        id: 10,
        name: "With Title",
        handle: "withTitle",
        hasTitleField: true,
        fields: [{ handle: "publishDay", name: "Publish day", kind: "date" as const }],
      },
      {
        id: 20,
        name: "No Title",
        handle: "noTitle",
        hasTitleField: false,
        fields: [{ handle: "publishDay", name: "Publish day", kind: "date" as const }],
      },
    ];

    const wrapper = mount(EntryStepModal, {
      props: {
        open: true,
        stepType: "createEntry",
        settings: {
          section: 1,
          entryType: 10,
          title: "Old title",
          fields: { publishDay: "2026-12-26" },
        },
        sections: [
          { id: 1, name: "Blog", handle: "blog", type: "channel", entryTypeIds: [10, 20] },
        ],
        entryTypes: types,
        authors,
        dataGroups,
      },
    });

    await wrapper.findAll('input[name="entry-step-type"]')[1].setValue(true);
    await wrapper.get(".goto-fields").trigger("click");

    const twigToggle = wrapper.get(".twig-toggle input[type='checkbox']");

    await twigToggle.setValue(true);
    await twigToggle.setValue(false);

    await wrapper.get(".entry-modal-apply").trigger("click");

    const emitted = wrapper.emitted("apply")?.[0]?.[0] as Record<string, unknown>;

    expect(emitted).not.toHaveProperty("title");
    expect(emitted.fields).toEqual({ publishDay: "2026-12-26" });
  });
});
