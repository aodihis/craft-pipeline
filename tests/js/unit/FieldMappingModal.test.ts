import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import FieldMappingModal from "../../../resources/js/components/FieldMappingModal.vue";
import type {
  DataGroup,
  EntryFieldOption,
} from "../../../resources/js/components/FieldMappingModal.vue";

const fields: EntryFieldOption[] = [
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
  { handle: "hero", name: "Hero Image", type: "Assets", kind: "relation", relationType: "assets" },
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
];

const dataGroups: DataGroup[] = [{ label: "Trigger", paths: ["trigger.type"] }];

describe("FieldMappingModal", () => {
  it("maps native fields, CKEditor, relations, table rows, and matrix blocks and emits the result", async () => {
    const wrapper = mount(FieldMappingModal, {
      props: {
        open: false,
        entryTypeName: "Rich Article",
        fields,
        modelValue: {},
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    await wrapper.get(".mapping-input").setValue("Hello ");
    expect(wrapper.get(".mapping-token").text()).toBe("{{ trigger.type }}");
    await wrapper.get(".mapping-token").trigger("click");

    await wrapper.get('[data-map-field="rating"]').trigger("click");
    expect(wrapper.get(".mapping-input").attributes("type")).toBe("number");
    await wrapper.get(".mapping-input").setValue("5");

    await wrapper.get('[data-map-field="body"]').trigger("click");
    await wrapper.get(".mapping-textarea").setValue("<p>{{ trigger.type }}</p>");

    await wrapper.get('[data-map-field="featured"]').trigger("click");
    await wrapper.get('.mapping-control input[type="checkbox"]').setValue(true);

    await wrapper.get('[data-map-field="category"]').trigger("click");
    await wrapper.get(".mapping-select").setValue("guide");

    await wrapper.get('[data-map-field="tags"]').trigger("click");
    await wrapper.findAll('.mapping-control input[type="checkbox"]')[0].trigger("change");
    await wrapper.findAll('.mapping-control input[type="checkbox"]')[1].trigger("change");

    await wrapper.get('[data-map-field="hero"]').trigger("click");
    await wrapper.get(".mapping-input").setValue("12, 34");

    await wrapper.get('[data-map-field="cta"]').trigger("click");
    const linkInputs = wrapper.findAll(".mapping-input");
    await linkInputs[0].setValue("https://example.com");
    await linkInputs[1].setValue("Visit");

    await wrapper.get('[data-map-field="specs"]').trigger("click");
    await wrapper.get(".add-table-row").trigger("click");
    const tableInputs = wrapper.findAll(".mapping-input");
    await tableInputs[0].setValue("Key 1");
    await tableInputs[1].setValue("Val 1");

    await wrapper.get('[data-map-field="blocks"]').trigger("click");
    await wrapper.get(".add-matrix-block").trigger("click");
    const blockInputs = wrapper.findAll(".mapping-card .mapping-input");
    await blockInputs[0].setValue("Block Title");
    await blockInputs[1].setValue("Temp");
    await blockInputs[1].setValue("");
    await blockInputs[1].setValue("Caption text");
    await wrapper.get(".mapping-card .mapping-select").setValue("warm");
    await wrapper.get(".mapping-card .mapping-textarea").setValue("Block Copy");
    await wrapper.get('.mapping-card input[type="checkbox"]').setValue(true);
    await wrapper.get(".mapping-token").trigger("click");

    await wrapper.get(".mapping-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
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
    });
  });

  it("supports searching, Twig mode toggle, clearing, and removing rows/blocks", async () => {
    const wrapper = mount(FieldMappingModal, {
      props: {
        open: false,
        entryTypeName: "Rich Article",
        fields,
        modelValue: { category: "{{ trigger.type }}" },
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    await wrapper.get(".mapping-search").setValue("zzz");
    expect(wrapper.text()).toContain("No fields match.");

    await wrapper.get(".mapping-search").setValue("cat");
    expect(wrapper.findAll(".mapping-item")).toHaveLength(1);
    await wrapper.get('[data-map-field="category"]').trigger("click");
    expect((wrapper.get(".mapping-textarea").element as HTMLTextAreaElement).value).toBe(
      "{{ trigger.type }}",
    );

    await wrapper.get(".clear-mapped-field").trigger("click");
    await wrapper.get(".mapping-search").setValue("");

    await wrapper.get('[data-map-field="specs"]').trigger("click");
    await wrapper.get(".add-table-row").trigger("click");
    await wrapper.get(".add-table-row").trigger("click");
    await wrapper.get(".mapping-remove").trigger("click");
    await wrapper.get(".mapping-remove").trigger("click");

    await wrapper.get('[data-map-field="blocks"]').trigger("click");
    await wrapper.get(".add-matrix-block").trigger("click");
    await wrapper.get(".add-matrix-block").trigger("click");
    await wrapper.get(".mapping-remove").trigger("click");
    await wrapper.get(".mapping-remove").trigger("click");

    await wrapper.get('[data-map-field="featured"]').trigger("click");
    await wrapper.get('.twig-toggle input[type="checkbox"]').setValue(true);
    await wrapper.get(".mapping-textarea").setValue("{{ trigger.type == 'manual' }}");
    await wrapper.get('.twig-toggle input[type="checkbox"]').setValue(false);

    await wrapper.get('[data-map-field="tags"]').trigger("click");
    await wrapper.findAll('.mapping-control input[type="checkbox"]')[0].trigger("change");
    await wrapper.findAll('.mapping-control input[type="checkbox"]')[0].trigger("change");

    await wrapper.get('[data-map-field="cta"]').trigger("click");
    await wrapper.findAll(".mapping-input")[0].setValue("https://example.com");
    await wrapper.findAll(".mapping-input")[0].setValue("");

    await wrapper.get('[data-map-field="summary"]').trigger("click");
    await wrapper.get(".mapping-input").setValue("Temp");
    await wrapper.get(".mapping-input").setValue("");

    await wrapper.get(".mapping-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({});

    await wrapper.get(".mapping-cancel").trigger("click");
    await wrapper.get(".field-mapping-modal").trigger("craft-hide");
    expect(wrapper.emitted("close")).toHaveLength(2);
  });

  it("shows empty message when an entry type has no custom fields", async () => {
    const wrapper = mount(FieldMappingModal, {
      props: {
        open: true,
        entryTypeName: "Empty",
        fields: [],
        modelValue: {},
        dataGroups,
      },
    });

    expect(wrapper.text()).toContain("no custom fields");
  });
});
