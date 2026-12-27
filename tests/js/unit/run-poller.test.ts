import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { registerRunPoller } from "../../../resources/js/run-poller";

registerRunPoller();

interface MountOptions {
  url?: string;
  active?: boolean;
  etag?: string;
  interval?: string;
  html?: string;
}

function mountPoller(options: MountOptions = {}): HTMLElement {
  const el = document.createElement("pipe-run-poller");

  if (options.url !== undefined) {
    el.setAttribute("url", options.url);
  }

  if (options.active) {
    el.setAttribute("active", "");
  }

  if (options.etag !== undefined) {
    el.setAttribute("etag", options.etag);
  }

  if (options.interval !== undefined) {
    el.setAttribute("interval", options.interval);
  }

  el.innerHTML = options.html ?? "<div class='initial'>Queued</div>";
  document.body.appendChild(el);

  return el;
}

function setDocumentHidden(hidden: boolean): void {
  Object.defineProperty(document, "hidden", {
    configurable: true,
    value: hidden,
  });

  document.dispatchEvent(new Event("visibilitychange"));
}

function jsonResponse(body: { inProgress: boolean; html: string }, etag?: string): Response {
  const headers = new Headers({ "Content-Type": "application/json" });

  if (etag) {
    headers.set("ETag", etag);
  }

  return new Response(JSON.stringify(body), { status: 200, headers });
}

describe("PipeRunPoller", () => {
  beforeEach(() => {
    vi.useFakeTimers();
    setDocumentHidden(false);
  });

  afterEach(() => {
    document.body.innerHTML = "";
    vi.unstubAllGlobals();
    vi.useRealTimers();
    setDocumentHidden(false);
  });

  it("does not poll when the active attribute is absent", async () => {
    const fetchMock = vi.fn();
    vi.stubGlobal("fetch", fetchMock);

    mountPoller({ url: "/admin/pipeline/runs/1/status", active: false, interval: "500" });

    await vi.advanceTimersByTimeAsync(2000);

    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("handles 304 unchanged polls, updates DOM with preserved open step details, and stops when finished", async () => {
    const fetchMock = vi
      .fn<typeof fetch>()
      .mockResolvedValueOnce(new Response(null, { status: 304 }))
      .mockResolvedValueOnce(
        jsonResponse(
          {
            inProgress: true,
            html: [
              "<ol>",
              "<li data-step-id='10'><details><summary>Step 1</summary></details></li>",
              "<li data-step-id='11'><details><summary>Step 2</summary></details></li>",
              "</ol>",
            ].join(""),
          },
          '"tag-2"',
        ),
      )
      .mockResolvedValueOnce(
        jsonResponse(
          {
            inProgress: false,
            html: [
              "<ol>",
              "<li data-step-id='10'><details><summary>Step 1</summary></details></li>",
              "<li data-step-id='11'><details open><summary>Step 2 failed</summary></details></li>",
              "</ol>",
            ].join(""),
          },
          '"tag-3"',
        ),
      );

    vi.stubGlobal("fetch", fetchMock);

    const el = mountPoller({
      url: "/admin/pipeline/runs/42/status",
      active: true,
      etag: '"tag-1"',
      interval: "500",
      html: "<ol><li data-step-id='10'><details open><summary>Step 1</summary></details></li></ol>",
    });

    await vi.advanceTimersByTimeAsync(500);

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(fetchMock.mock.calls[0]?.[0]).toBe("/admin/pipeline/runs/42/status");
    expect(fetchMock.mock.calls[0]?.[1]?.headers).toMatchObject({
      "If-None-Match": '"tag-1"',
      Accept: "application/json",
    });

    await vi.advanceTimersByTimeAsync(500);

    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(el.querySelector("[data-step-id='10'] details")?.hasAttribute("open")).toBe(true);
    expect(el.querySelector("[data-step-id='11'] details")?.hasAttribute("open")).toBe(false);

    await vi.advanceTimersByTimeAsync(500);

    expect(fetchMock).toHaveBeenCalledTimes(3);
    expect(fetchMock.mock.calls[2]?.[1]?.headers).toMatchObject({ "If-None-Match": '"tag-2"' });
    expect(el.querySelector("[data-step-id='10'] details")?.hasAttribute("open")).toBe(true);
    expect(el.querySelector("[data-step-id='11'] details")?.hasAttribute("open")).toBe(true);
    expect(el.hasAttribute("active")).toBe(false);

    await vi.advanceTimersByTimeAsync(2000);

    expect(fetchMock).toHaveBeenCalledTimes(3);
  });

  it("pauses polling while the tab is hidden and polls immediately when visible again", async () => {
    const fetchMock = vi
      .fn<typeof fetch>()
      .mockResolvedValue(jsonResponse({ inProgress: true, html: "<div>Running</div>" }, '"tag-2"'));

    vi.stubGlobal("fetch", fetchMock);

    mountPoller({
      url: "/admin/pipeline/runs/7/status",
      active: true,
      interval: "1000",
    });

    setDocumentHidden(true);
    await vi.advanceTimersByTimeAsync(5000);

    expect(fetchMock).not.toHaveBeenCalled();

    setDocumentHidden(false);
    await Promise.resolve();

    expect(fetchMock).toHaveBeenCalledTimes(1);
  });

  it("stops immediately on 403/404 and backs off before stopping after repeated server errors", async () => {
    const forbiddenFetch = vi
      .fn<typeof fetch>()
      .mockResolvedValue(new Response(null, { status: 403 }));

    vi.stubGlobal("fetch", forbiddenFetch);

    const forbiddenEl = mountPoller({
      url: "/admin/pipeline/runs/8/status",
      active: true,
      interval: "500",
    });

    await vi.advanceTimersByTimeAsync(500);

    expect(forbiddenFetch).toHaveBeenCalledTimes(1);
    expect(forbiddenEl.hasAttribute("active")).toBe(false);

    await vi.advanceTimersByTimeAsync(2000);
    expect(forbiddenFetch).toHaveBeenCalledTimes(1);

    forbiddenEl.remove();

    const failingFetch = vi
      .fn<typeof fetch>()
      .mockResolvedValue(new Response(null, { status: 500 }));

    vi.stubGlobal("fetch", failingFetch);

    const failingEl = mountPoller({
      url: "/admin/pipeline/runs/9/status",
      active: true,
      interval: "100",
    });

    await vi.advanceTimersByTimeAsync(100);
    expect(failingFetch).toHaveBeenCalledTimes(1);

    await vi.advanceTimersByTimeAsync(200);
    expect(failingFetch).toHaveBeenCalledTimes(2);

    await vi.advanceTimersByTimeAsync(400);
    expect(failingFetch).toHaveBeenCalledTimes(3);

    await vi.advanceTimersByTimeAsync(800);
    expect(failingFetch).toHaveBeenCalledTimes(4);

    await vi.advanceTimersByTimeAsync(1600);
    expect(failingFetch).toHaveBeenCalledTimes(5);
    expect(failingEl.hasAttribute("active")).toBe(false);

    await vi.advanceTimersByTimeAsync(20000);
    expect(failingFetch).toHaveBeenCalledTimes(5);
  });

  it("ignores malformed 200 JSON payloads without wiping the existing DOM", async () => {
    const fetchMock = vi.fn<typeof fetch>().mockResolvedValue(
      new Response(JSON.stringify({ unexpected: true }), {
        status: 200,
        headers: { "Content-Type": "application/json" },
      }),
    );

    vi.stubGlobal("fetch", fetchMock);

    const el = mountPoller({
      url: "/admin/pipeline/runs/10/status",
      active: true,
      interval: "200",
      html: "<div class='keep'>Still here</div>",
    });

    await vi.advanceTimersByTimeAsync(200);

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(el.querySelector(".keep")?.textContent).toBe("Still here");
  });

  it("aborts in-flight requests and stops polling when disconnected from the DOM", async () => {
    let aborted = false;

    const fetchMock = vi.fn<typeof fetch>((_input, init) => {
      return new Promise((_resolve, reject) => {
        init?.signal?.addEventListener("abort", () => {
          aborted = true;
          reject(new DOMException("Aborted", "AbortError"));
        });
      });
    });

    vi.stubGlobal("fetch", fetchMock);

    const el = mountPoller({
      url: "/admin/pipeline/runs/12/status",
      active: true,
      interval: "200",
    });

    await vi.advanceTimersByTimeAsync(200);
    expect(fetchMock).toHaveBeenCalledTimes(1);

    el.remove();
    await vi.advanceTimersByTimeAsync(2000);

    expect(aborted).toBe(true);
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });
});
