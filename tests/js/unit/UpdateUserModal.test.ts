import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import UpdateUserModal from "../../../resources/js/components/UpdateUserModal.vue";
import type { DataGroup, EntryFieldOption, Option } from "../../../resources/js/editor/types";

const userGroups: Option[] = [
  { id: 1, name: "Editors", handle: "editors" },
  { id: 2, name: "Members", handle: "members" },
];

const userFields: EntryFieldOption[] = [
  { handle: "company", name: "Company", type: "Plain Text", kind: "text" },
  { handle: "subscribed", name: "Subscribed", type: "Lightswitch", kind: "lightswitch" },
  { handle: "tags", name: "Tags", type: "Checkboxes", kind: "multiSelect" },
  { handle: "bio", name: "Bio" },
];

const dataGroups: DataGroup[] = [
  {
    label: "Trigger (user_saved)",
    paths: ["user_saved.data.user.id", "user_saved.data.user.name"],
  },
];

describe("UpdateUserModal", () => {
  it("configures target user, profile names, status, replacement groups, and custom fields", async () => {
    const wrapper = mount(UpdateUserModal, {
      props: {
        open: false,
        settings: {},
        userGroups,
        userFields,
        dataGroups,
        hasUserTrigger: false,
      },
    });

    await wrapper.setProps({ open: true });

    expect(wrapper.get(".update-user-id-input").classes()).toContain("is-missing");
    await wrapper.get(".update-user-id-input").setValue("{{ find_users.data.ids[0] }}");
    expect(wrapper.get(".update-user-id-input").classes()).not.toContain("is-missing");

    await wrapper.get(".update-user-fullname-input").setValue("Ada Lovelace");
    await wrapper.get(".update-user-firstname-input").setValue("Ada");
    await wrapper.get(".update-user-lastname-input").setValue("Lovelace");
    await wrapper.get(".update-user-status-select").setValue("activate");

    await wrapper.get(".update-user-groups-mode").setValue("replace");
    expect(wrapper.text()).toContain("saving will remove all groups");

    await wrapper.get(".update-user-group-search").setValue("mem");
    expect(wrapper.findAll(".picker-list input")).toHaveLength(1);
    await wrapper.get(".update-user-group-search").setValue("");
    await wrapper.findAll(".picker-list input")[0].trigger("change");
    await wrapper.findAll(".picker-list input")[1].trigger("change");
    await wrapper.findAll(".picker-list input")[0].trigger("change");

    await wrapper.get(".goto-fields").trigger("click");
    await wrapper.get(".mapping-sidebar .mapping-search").setValue("comp");
    expect(wrapper.findAll(".mapping-item")).toHaveLength(1);
    await wrapper.get(".mapping-sidebar .mapping-search").setValue("");

    await wrapper.get(".mapping-control .mapping-input").setValue("Analytical Engines");

    await wrapper.findAll(".mapping-item")[1].trigger("click");
    await wrapper.get(".twig-toggle input").setValue(true);
    await wrapper.get(".mapping-control .mapping-textarea").setValue("{{ true }}");
    await wrapper.get(".twig-toggle input").setValue(false);
    expect(wrapper.findAll(".mapped-dot")).toHaveLength(1);

    await wrapper.get(".update-user-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      user: "{{ find_users.data.ids[0] }}",
      fullName: "Ada Lovelace",
      firstName: "Ada",
      lastName: "Lovelace",
      groups: [2],
      status: "activate",
      fields: {
        company: "Analytical Engines",
      },
    });
  });

  it("preserves keep vs clear groups semantics, hydrates handles/strings and Twig fields, and closes cleanly", async () => {
    const wrapper = mount(UpdateUserModal, {
      props: {
        open: false,
        settings: {
          user: 42,
          groups: [],
          fields: {
            subscribed: "{{ user_saved.data.user.admin }}",
            company: "Old Co",
            tags: ["vip"],
            bio: { text: "Hello" },
          },
        },
        userGroups,
        userFields,
        dataGroups,
        hasUserTrigger: true,
      },
    });

    await wrapper.setProps({ open: true });

    expect((wrapper.get(".update-user-groups-mode").element as HTMLSelectElement).value).toBe(
      "clear",
    );
    expect(wrapper.text()).toContain("All group memberships will be removed");

    await wrapper.get(".tab-fields").trigger("click");
    expect(wrapper.findAll(".mapped-dot")).toHaveLength(4);
    await wrapper.get(".clear-mapped-field").trigger("click");
    expect(wrapper.findAll(".mapped-dot")).toHaveLength(3);

    await wrapper.get(".update-user-modal-apply").trigger("click");
    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      user: "42",
      groups: [],
      fields: {
        subscribed: "{{ user_saved.data.user.admin }}",
        tags: ["vip"],
        bio: { text: "Hello" },
      },
    });

    await wrapper.setProps({
      open: false,
      settings: { groups: "editors, members" },
    });
    await wrapper.setProps({ open: true });
    expect((wrapper.get(".update-user-groups-mode").element as HTMLSelectElement).value).toBe(
      "replace",
    );

    await wrapper.get(".update-user-groups-mode").setValue("keep");
    await wrapper.get(".update-user-modal-apply").trigger("click");
    expect(wrapper.emitted("apply")?.[1]?.[0]).toEqual({});

    await wrapper.get(".update-user-modal-cancel").trigger("click");
    await wrapper.get(".update-user-modal").trigger("craft-hide");
    expect(wrapper.emitted("close")).toHaveLength(2);
  });

  it("handles Craft Solo/Team without user groups or custom user fields", async () => {
    const wrapper = mount(UpdateUserModal, {
      props: {
        open: true,
        settings: { groups: [1] },
        userGroups: [],
        userFields: [],
        dataGroups,
        hasUserTrigger: true,
      },
    });

    expect(wrapper.text()).toContain("User groups require Craft Pro.");
    expect(wrapper.get(".update-user-id-input").classes()).not.toContain("is-missing");

    await wrapper.get(".update-user-fullname-input").setValue("Ada Lovelace");
    await wrapper.get(".update-user-modal-apply").trigger("click");
    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      fullName: "Ada Lovelace",
      groups: [1],
    });

    await wrapper.get(".tab-fields").trigger("click");
    expect(wrapper.text()).toContain("No custom user fields configured.");
  });
});
