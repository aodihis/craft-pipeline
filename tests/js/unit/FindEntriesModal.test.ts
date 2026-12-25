import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import FindEntriesModal from "../../../resources/js/components/FindEntriesModal.vue";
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
    name: "Article",
    handle: "article",
    fields: [
      { handle: "summary", name: "Summary", type: "Plain Text", kind: "text" },
      { handle: "blocks", name: "Blocks", type: "Matrix", kind: "matrix" },
    ],
  },
  { id: 11, name: "Video", handle: "video", fields: [] },
];

const sites: Option[] = [{ id: 1, name: "Default", handle: "default" }];
const authors: Option[] = [{ id: 5, name: "Ada Lovelace", handle: "ada" }];
const dataGroups: DataGroup[] = [{ label: "Trigger", paths: ["trigger.type"] }];

describe("FindEntriesModal", () => {
  it("configures optional sections/types, status, site, built-in filters, and custom field filters", async () => {
    const wrapper = mount(FindEntriesModal, {
      props: {
        open: false,
        settings: {},
        sections,
        entryTypes,
        sites,
        authors,
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    await wrapper.get(".find-limit-input").setValue("10");
    await wrapper.get(".find-status-select").setValue("disabled");
    await wrapper.get(".find-site-select").setValue("1");

    await wrapper.get(".find-section-search").setValue("bl");
    expect(wrapper.findAll(".picker-list")[0].findAll("input")).toHaveLength(1);
    await wrapper.get(".find-section-search").setValue("");
    await wrapper.findAll(".picker-list")[0].findAll("input")[0].trigger("change");

    await wrapper.get(".find-type-search").setValue("art");
    expect(wrapper.findAll(".picker-list")[1].findAll("input")).toHaveLength(1);
    await wrapper.findAll(".picker-list")[1].findAll("input")[0].trigger("change");

    await wrapper.get(".tab-filters").trigger("click");

    await wrapper.get(".filter-search-input").setValue("hello");
    await wrapper.get(".filter-post-date").setValue(">= 2026-01-01");
    await wrapper.get(".filter-related-to").setValue("{{ entry.id }}");
    await wrapper.get(".filter-author-trigger").trigger("click");
    await wrapper.get(".filter-author-search").setValue("ada");
    await wrapper.findAll(".dropdown-option")[1].trigger("click");

    expect(wrapper.findAll(".field-filter-select option").map((o) => o.text())).toEqual([
      "Summary (summary)",
    ]);
    await wrapper.get(".add-field-filter").trigger("click");
    await wrapper.get(".field-filter-value").setValue("featured");

    await wrapper.get(".find-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      limit: 10,
      sections: [1],
      entryTypes: [10],
      siteId: 1,
      status: "disabled",
      criteria: {
        search: "hello",
        postDate: ">= 2026-01-01",
        relatedTo: "{{ entry.id }}",
        authorId: "5",
        summary: "featured",
      },
    });
  });

  it("supports Twig array mode, token insertion, toggling/removing filters, and closing", async () => {
    const wrapper = mount(FindEntriesModal, {
      props: {
        open: false,
        settings: {
          limit: 5,
          section: "blog",
          entryType: "article",
          criteria: { search: "old", summary: "v" },
        },
        sections,
        entryTypes,
        sites,
        authors,
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    await wrapper.findAll(".picker-list")[0].findAll("input")[0].trigger("change");
    await wrapper.findAll(".picker-list")[1].findAll("input")[0].trigger("change");

    await wrapper.get(".tab-filters").trigger("click");
    await wrapper.get(".remove-filter-btn").trigger("click");
    await wrapper.get(".mode-twig").trigger("click");
    await wrapper.get(".twig-criteria-input").setValue("{ search: ");
    await wrapper.get(".twig-filter-token").trigger("click");
    expect((wrapper.get(".twig-criteria-input").element as HTMLTextAreaElement).value).toBe(
      "{ search: trigger.type",
    );
    await wrapper.get(".twig-criteria-input").setValue("{ search: trigger.type }");

    await wrapper.get(".find-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      limit: 5,
      criteriaTwig: "{ search: trigger.type }",
    });

    await wrapper.get(".find-modal-cancel").trigger("click");
    await wrapper.get(".find-entries-modal").trigger("craft-hide");
    expect(wrapper.emitted("close")).toHaveLength(2);
  });
});
