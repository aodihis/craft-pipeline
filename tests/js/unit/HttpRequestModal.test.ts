import { flushPromises, mount } from "@vue/test-utils";
import { afterEach, describe, expect, it, vi } from "vitest";
import HttpRequestModal from "../../../resources/js/components/HttpRequestModal.vue";
import type { DataGroup } from "../../../resources/js/components/EntryStepModal.vue";
import type { EnvVarOption } from "../../../resources/js/components/HttpRequestModal.vue";

const envVars: EnvVarOption[] = [
  { name: "$API_BASE_URL", hint: "https://api.example.com" },
  { name: "$API_SECRET_KEY", hint: "••••••" },
];

const dataGroups: DataGroup[] = [{ label: "Entry", paths: ["entry.id", "entry.title"] }];

afterEach(() => {
  vi.restoreAllMocks();
  document.cookie = "XSRF-TOKEN=; max-age=0";
});

describe("HttpRequestModal", () => {
  it("configures method, URL with env picker, auth, headers, and runs a test request to infer schema", async () => {
    const fetchMock = vi.spyOn(globalThis, "fetch").mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          ok: true,
          status: 200,
          body: { id: 99, title: "Hello" },
          schema: {
            type: "object",
            properties: {
              id: { type: "integer" },
              title: { type: "string" },
            },
          },
        }),
        { status: 200, headers: { "Content-Type": "application/json" } },
      ),
    );

    const wrapper = mount(HttpRequestModal, {
      props: {
        open: false,
        handle: "fetch_item",
        settings: {},
        envVars,
        testHttpUrl: "/admin/pipeline/test-http",
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    await wrapper.get(".http-method-select").setValue("POST");
    await wrapper.get(".env-btn").trigger("click");
    await wrapper.get(".env-search").setValue("base");
    await wrapper.get(".env-option").trigger("click");
    expect((wrapper.get(".http-url-input").element as HTMLInputElement).value).toBe(
      "$API_BASE_URL",
    );
    await wrapper
      .get(".http-url-input")
      .setValue(`${(wrapper.get(".http-url-input").element as HTMLInputElement).value}/items/`);
    await wrapper.get(".http-url-input").trigger("focus");
    await wrapper.findAll(".http-data-token")[0].trigger("click");

    await wrapper.get(".http-body-input").trigger("focus");
    await wrapper.get(".http-body-input").setValue('{"title":"');
    await wrapper.findAll(".http-data-token")[1].trigger("click");

    const tabs = wrapper.findAll(".modal-tab");

    await tabs[1].trigger("click");
    expect(wrapper.get(".env-callout").text()).toContain(".env");

    await wrapper.get(".http-auth-type").setValue("apiKey");
    await wrapper.get(".http-auth-header").setValue("X-Api-Key");
    await wrapper.get(".auth-env-btn").trigger("click");
    await wrapper.findAll(".env-option")[1].trigger("click");

    await wrapper.get(".add-header-btn").trigger("click");
    await wrapper.get(".header-name").setValue("X-Trace");
    await wrapper.get(".header-value").setValue("Bearer ");
    await wrapper.get(".header-env-btn").trigger("click");
    await wrapper.findAll(".env-option")[1].trigger("click");

    await tabs[2].trigger("click");
    await wrapper.get(".http-sample-input").setValue('{"entry":{"id":1}}');
    await wrapper.get(".send-test-btn").trigger("click");
    await flushPromises();

    expect(fetchMock).toHaveBeenCalledWith(
      "/admin/pipeline/test-http",
      expect.objectContaining({ method: "POST" }),
    );
    expect(wrapper.get(".test-output craft-badge").text()).toBe("HTTP 200");
    expect((wrapper.get(".http-schema-input").element as HTMLTextAreaElement).value).toContain(
      '"title"',
    );

    await wrapper.get(".http-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      method: "POST",
      url: "$API_BASE_URL/items/{{ entry.id }}",
      body: '{"title":"{{ entry.title }}',
      auth: { type: "apiKey", header: "X-Api-Key", value: "$API_SECRET_KEY" },
      headers: [{ name: "X-Trace", value: "Bearer ${API_SECRET_KEY}" }],
      responseSchema: {
        type: "object",
        properties: {
          id: { type: "integer" },
          title: { type: "string" },
        },
      },
    });
  });

  it("validates schema and sample JSON, handles test failures, and supports basic auth and cancel", async () => {
    vi.spyOn(globalThis, "fetch")
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ ok: false, error: "HTTP 500" }), {
          status: 422,
          headers: { "Content-Type": "application/json" },
        }),
      )
      .mockRejectedValueOnce(new Error("offline"));

    const wrapper = mount(HttpRequestModal, {
      props: {
        open: false,
        handle: "hook",
        settings: {
          method: "PUT",
          url: "https://example.com/hook",
          auth: { type: "basic", username: "$USER", password: "$PASS" },
          headers: { Accept: "application/json" },
          body: { ok: true },
        },
        envVars,
        testHttpUrl: "/admin/pipeline/test-http",
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    const tabs = wrapper.findAll(".modal-tab");

    await tabs[1].trigger("click");
    expect((wrapper.get(".http-auth-username").element as HTMLInputElement).value).toBe("$USER");
    await wrapper.get(".remove-btn").trigger("click");

    await tabs[2].trigger("click");
    await wrapper.get(".http-sample-input").setValue("{bad");
    expect(wrapper.get(".error-text").text()).toContain("Invalid sample data");

    await wrapper.get(".http-sample-input").setValue("");
    await wrapper.get(".send-test-btn").trigger("click");
    await flushPromises();
    expect(wrapper.get(".test-output .error-text").text()).toBe("HTTP 500");

    await wrapper.get(".send-test-btn").trigger("click");
    await flushPromises();
    expect(wrapper.get(".test-output .error-text").text()).toContain("Could not reach the server");

    await wrapper.get(".http-schema-input").setValue("{bad");
    expect(wrapper.get(".http-modal-apply").attributes("disabled")).toBeDefined();

    await wrapper.get(".http-schema-input").setValue("[]");
    expect(wrapper.get(".schema-section .error-text").text()).toContain("JSON object");

    await wrapper.get(".http-sample-input").setValue("[]");
    expect(wrapper.get(".test-section .error-text").text()).toContain("JSON object");

    await wrapper.get(".http-modal-cancel").trigger("click");
    expect(wrapper.emitted("close")).toHaveLength(1);
  });

  it("supports basic auth env pickers, manual applyDetectedSchema, and CSRF headers on test request", async () => {
    const meta = document.createElement("meta");

    meta.name = "csrf-token";
    meta.content = "meta-tok";
    document.head.appendChild(meta);
    document.cookie = "XSRF-TOKEN=cookie-tok";

    const fetchMock = vi.spyOn(globalThis, "fetch").mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          ok: true,
          status: 200,
          body: "x".repeat(2050),
          schema: { type: "object", properties: { fresh: { type: "boolean" } } },
        }),
        { status: 200, headers: { "Content-Type": "application/json" } },
      ),
    );

    const wrapper = mount(HttpRequestModal, {
      props: {
        open: false,
        handle: "hook",
        settings: {
          url: "https://example.com/hook",
          auth: { type: "basic" },
          responseSchema: { type: "object", properties: { old: { type: "string" } } },
        },
        envVars,
        testHttpUrl: "/admin/pipeline/test-http",
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    const tabs = wrapper.findAll(".modal-tab");

    await tabs[1].trigger("click");
    const authEnvButtons = wrapper.findAll(".two-col .env-btn");

    await authEnvButtons[0].trigger("click");
    await wrapper.findAll(".env-option")[0].trigger("click");
    await authEnvButtons[1].trigger("click");
    await wrapper.findAll(".env-option")[1].trigger("click");

    await tabs[2].trigger("click");
    await wrapper.get(".send-test-btn").trigger("click");
    await flushPromises();

    expect(fetchMock).toHaveBeenCalledWith(
      "/admin/pipeline/test-http",
      expect.objectContaining({
        headers: expect.objectContaining({
          "X-CSRF-TOKEN": "meta-tok",
          "X-XSRF-TOKEN": "cookie-tok",
        }),
      }),
    );
    expect(wrapper.get(".test-body").text()).toContain("...");

    await wrapper.get(".apply-schema-btn").trigger("click");
    await wrapper.get(".http-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      method: "GET",
      url: "https://example.com/hook",
      auth: { type: "basic", username: "$API_BASE_URL", password: "$API_SECRET_KEY" },
      responseSchema: { type: "object", properties: { fresh: { type: "boolean" } } },
    });

    meta.remove();
  });

  it("ignores stale test responses after close, handles non-JSON errors, shifts env picker on header removal, and disables auth autocomplete", async () => {
    let resolveFetch!: (value: unknown) => void;

    const fetchMock = vi
      .fn()
      .mockImplementationOnce(
        () =>
          new Promise((resolve) => {
            resolveFetch = resolve;
          }),
      )
      .mockResolvedValueOnce({
        ok: false,
        status: 502,
        json: async () => {
          throw new SyntaxError("Unexpected token <");
        },
      });

    vi.stubGlobal("fetch", fetchMock);

    const wrapper = mount(HttpRequestModal, {
      props: {
        open: true,
        handle: "hook",
        settings: {
          url: "https://example.com/hook",
          auth: { type: "bearer", token: "$API_SECRET_KEY" },
          headers: [
            { name: "X-First", value: "1" },
            { name: "X-Second", value: "2" },
          ],
        },
        envVars,
        testHttpUrl: "/admin/pipeline/test-http",
        dataGroups,
      },
    });

    const tabs = wrapper.findAll(".modal-tab");

    await tabs[1].trigger("click");
    expect(wrapper.get(".http-auth-token").attributes("autocomplete")).toBe("off");

    const envButtons = wrapper.findAll(".header-row .env-btn");

    await envButtons[1].trigger("click");
    expect(wrapper.find(".env-panel").exists()).toBe(true);

    await wrapper.findAll(".header-row .remove-btn")[0].trigger("click");
    expect(wrapper.find(".env-panel").exists()).toBe(false);

    await tabs[2].trigger("click");
    await wrapper.get(".send-test-btn").trigger("click");
    await wrapper.setProps({ open: false });

    resolveFetch({
      ok: true,
      status: 200,
      json: async () => ({
        ok: true,
        status: 200,
        body: { leaked: true },
        schema: { type: "object" },
      }),
    });
    await flushPromises();

    await wrapper.setProps({ open: true });
    await tabs[2].trigger("click");
    expect(wrapper.get(".send-test-btn").attributes("disabled")).toBe("false");
    expect(wrapper.find(".test-body").exists()).toBe(false);

    await wrapper.get(".send-test-btn").trigger("click");
    await flushPromises();
    expect(wrapper.get(".test-output .error-text").text()).toContain("502");

    vi.unstubAllGlobals();
  });

  it("configures file upload, followRedirects, and failOnError options and restores saved values", async () => {
    const wrapper = mount(HttpRequestModal, {
      props: {
        open: false,
        handle: "upload",
        settings: {},
        envVars,
        testHttpUrl: "/admin/pipeline/test-http",
        dataGroups,
      },
    });

    await wrapper.setProps({ open: true });

    await wrapper.get(".http-method-select").setValue("POST");
    await wrapper.get(".http-url-input").setValue("https://api.example.com/upload");
    await wrapper.get(".http-file-asset-input").trigger("focus");
    await wrapper.findAll(".http-data-token")[0].trigger("click");
    await wrapper.get(".http-file-field-input").setValue("document");
    await wrapper.get(".http-follow-redirects").setValue(true);
    await wrapper.get(".http-fail-on-error").setValue(false);

    await wrapper.get(".http-modal-apply").trigger("click");

    expect(wrapper.emitted("apply")?.[0]?.[0]).toEqual({
      method: "POST",
      url: "https://api.example.com/upload",
      fileAssetId: "{{ entry.id }}",
      fileField: "document",
      followRedirects: true,
      failOnError: false,
    });

    await wrapper.setProps({
      open: false,
      settings: {
        method: "POST",
        url: "https://api.example.com/upload",
        fileAssetId: 42,
        fileField: "attachment",
        followRedirects: true,
        failOnError: false,
      },
    });
    await wrapper.setProps({ open: true });

    expect((wrapper.get(".http-file-asset-input").element as HTMLInputElement).value).toBe("42");
    expect((wrapper.get(".http-file-field-input").element as HTMLInputElement).value).toBe(
      "attachment",
    );
    expect((wrapper.get(".http-follow-redirects").element as HTMLInputElement).checked).toBe(true);
    expect((wrapper.get(".http-fail-on-error").element as HTMLInputElement).checked).toBe(false);
  });
});
