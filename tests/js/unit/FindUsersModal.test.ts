import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import FindUsersModal from "../../../resources/js/components/FindUsersModal.vue";
import type { DataGroup, EntryFieldOption, Option } from "../../../resources/js/editor/types";

const userGroups: Option[] = [
  { id: 1, name: "Editors", handle: "editors" },
  { id: 2, name: "Members", handle: "members" },
];

const userFields: EntryFieldOption[] = [
  { handle: "company", name: "Company", type: "Plain Text", kind: "text" },
  { handle: "notes", name: "Notes", type: "Matrix", kind: "matrix" },
];

const dataGroups: DataGroup[] = [
  { label: "Trigger (user_saved)", paths: ["user_saved.data.user.email"] },
];

describe("FindUsersModal", () => {
  it("configures limit, status, admin, user groups, built-in criteria, and non-Matrix custom field filters", async () => {
    const wrapper = mount(FindUsersModal, {
      props: {
        open: false,
        settings: {},
        userGroups,
        userFields,
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    expect(wrapper.get(".find-users-limit-input").classes()).toContain("is-missing");
    await wrapper.get(".find-users-limit-input").setValue("1001");
    expect(wrapper.get(".find-users-limit-input").classes()).toContain("is-missing");
    await wrapper.get(".find-users-limit-input").setValue("25");
    expect(wrapper.get(".find-users-limit-input").classes()).not.toContain("is-missing");

    await wrapper.get(".find-users-status-select").setValue("suspended");
    await wrapper.get(".find-users-admin-select").setValue("false");

    await wrapper.get(".find-users-group-search").setValue("edit");
    expect(wrapper.findAll(".picker-list input")).toHaveLength(1);
    await wrapper.get(".find-users-group-search").setValue("");
    await wrapper.findAll(".picker-list input")[0].trigger("change");

    await wrapper.get(".tab-filters").trigger("click");

    await wrapper.get(".filter-search-input").setValue("ada");
    await wrapper.get(".filter-username-input").setValue("ada_l");
    await wrapper.get(".filter-email-input").setValue("ada@example.com");
    await wrapper.get(".filter-fullname-input").setValue("Ada Lovelace");
    await wrapper.get(".filter-firstname-input").setValue("Ada");
    await wrapper.get(".filter-lastname-input").setValue("Lovelace");
    await wrapper.get(".filter-related-to").setValue("12");
    await wrapper.get(".filter-date-created").setValue(">= 2026-01-01");
    await wrapper.get(".filter-last-login-date").setValue(">= 2026-06-01");
    await wrapper.get(".filter-affiliated-site").setValue("1");
    await wrapper.get(".filter-order-by").setValue("dateCreated desc");
    await wrapper.get(".filter-offset-input").setValue("5");

    expect(wrapper.findAll(".field-filter-select option").map((o) => o.text())).toEqual([
      "Company (company)",
    ]);
    await wrapper.get(".add-field-filter").trigger("click");
    await wrapper.get(".add-field-filter").trigger("click");
    expect(wrapper.findAll(".field-filter-row")).toHaveLength(1);
    await wrapper.get(".field-filter-value").setValue("Acme");

    await wrapper.get(".find-users-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      limit: 25,
      groups: [1],
      status: "suspended",
      admin: false,
      criteria: {
        search: "ada",
        username: "ada_l",
        email: "ada@example.com",
        fullName: "Ada Lovelace",
        firstName: "Ada",
        lastName: "Lovelace",
        relatedTo: "12",
        dateCreated: ">= 2026-01-01",
        lastLoginDate: ">= 2026-06-01",
        affiliatedSiteId: "1",
        orderBy: "dateCreated desc",
        offset: "5",
        company: "Acme",
      },
    });
  });

  it("supports Twig array mode, token insertion, legacy singular group, removing filters, and closing", async () => {
    const wrapper = mount(FindUsersModal, {
      props: {
        open: false,
        settings: {
          limit: 10,
          group: "editors",
          admin: true,
          criteria: { search: "old", company: ["Acme"], activeFlag: true },
        },
        userGroups,
        userFields,
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    expect((wrapper.get(".find-users-admin-select").element as HTMLSelectElement).value).toBe(
      "true",
    );
    await wrapper.findAll(".picker-list input")[0].trigger("change");

    await wrapper.get(".tab-filters").trigger("click");
    expect(wrapper.findAll(".field-filter-row")).toHaveLength(2);
    await wrapper.findAll(".remove-filter-btn")[0].trigger("click");

    await wrapper.get(".mode-twig").trigger("click");
    await wrapper.get(".twig-criteria-input").setValue("{ email: ");
    await wrapper.get(".twig-filter-token").trigger("click");
    expect((wrapper.get(".twig-criteria-input").element as HTMLTextAreaElement).value).toBe(
      "{ email: user_saved.data.user.email",
    );
    await wrapper.get(".twig-criteria-input").setValue("{ email: user_saved.data.user.email }");

    await wrapper.get(".find-users-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      limit: 10,
      admin: true,
      criteriaTwig: "{ email: user_saved.data.user.email }",
    });

    await wrapper.get(".find-users-modal-cancel").trigger("click");
    await wrapper.get(".find-users-modal").trigger("craft-hide");
    expect(wrapper.emitted("close")).toHaveLength(2);
  });

  it("handles Craft Solo/Team without user groups or custom fields and omits invalid limits", async () => {
    const wrapper = mount(FindUsersModal, {
      props: {
        open: true,
        settings: {
          groups: [1],
          criteriaTwig: "{ search: 'vip' }",
        },
        userGroups: [],
        userFields: [],
        dataGroups,
      },
    });

    expect(wrapper.text()).toContain("No user groups available");
    await wrapper.get(".tab-filters").trigger("click");
    await wrapper.get(".mode-builder").trigger("click");
    expect(wrapper.text()).toContain("No custom user fields available.");

    await wrapper.get(".find-users-modal-apply").trigger("click");
    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({});
  });
});
