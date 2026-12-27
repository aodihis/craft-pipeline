interface RunStatusPayload {
  inProgress: boolean;
  html: string;
}

const DEFAULT_INTERVAL_MS = 2000;
const MAX_BACKOFF_MS = 15000;
const MAX_FAILURES = 5;
const STOP_STATUSES = new Set([401, 403, 404]);

function isRunStatusPayload(value: unknown): value is RunStatusPayload {
  if (typeof value !== "object" || value === null) {
    return false;
  }

  return (
    "inProgress" in value &&
    typeof value.inProgress === "boolean" &&
    "html" in value &&
    typeof value.html === "string"
  );
}

/**
 * Polls the run status endpoint while a run is in progress and updates the DOM.
 */
export class PipeRunPoller extends HTMLElement {
  private timerId: ReturnType<typeof setTimeout> | null = null;
  private controller: AbortController | null = null;
  private etag: string | null = null;
  private failures = 0;

  private readonly onVisibilityChange = (): void => {
    if (!this.hasAttribute("active")) {
      return;
    }

    if (document.hidden) {
      this.clearTimer();
      this.abortRequest();

      return;
    }

    this.clearTimer();
    void this.poll();
  };

  connectedCallback(): void {
    this.etag = this.getAttribute("etag");

    if (!this.hasAttribute("active")) {
      return;
    }

    document.addEventListener("visibilitychange", this.onVisibilityChange);

    if (!document.hidden) {
      this.schedule(this.intervalMs());
    }
  }

  disconnectedCallback(): void {
    this.stop();
  }

  private intervalMs(): number {
    const parsed = Number.parseInt(this.getAttribute("interval") ?? "", 10);

    return Number.isFinite(parsed) && parsed > 0 ? parsed : DEFAULT_INTERVAL_MS;
  }

  private schedule(delayMs: number): void {
    this.clearTimer();

    if (!this.isConnected || !this.hasAttribute("active") || document.hidden) {
      return;
    }

    this.timerId = setTimeout(() => {
      this.timerId = null;
      void this.poll();
    }, delayMs);
  }

  private clearTimer(): void {
    if (this.timerId !== null) {
      clearTimeout(this.timerId);
      this.timerId = null;
    }
  }

  private abortRequest(): void {
    if (this.controller !== null) {
      this.controller.abort();
      this.controller = null;
    }
  }

  private stop(): void {
    this.clearTimer();
    this.abortRequest();
    document.removeEventListener("visibilitychange", this.onVisibilityChange);
  }

  private deactivate(): void {
    this.removeAttribute("active");
    this.stop();
  }

  private async poll(): Promise<void> {
    const url = this.getAttribute("url");

    if (!url || !this.isConnected || !this.hasAttribute("active")) {
      return;
    }

    this.abortRequest();

    const controller = new AbortController();
    this.controller = controller;

    const headers: Record<string, string> = {
      Accept: "application/json",
      "X-Requested-With": "XMLHttpRequest",
    };

    if (this.etag) {
      headers["If-None-Match"] = this.etag;
    }

    try {
      const response = await fetch(url, {
        credentials: "same-origin",
        headers,
        signal: controller.signal,
      });

      if (controller.signal.aborted || !this.isConnected) {
        return;
      }

      if (response.status === 304) {
        this.failures = 0;
        this.schedule(this.intervalMs());

        return;
      }

      if (STOP_STATUSES.has(response.status)) {
        this.deactivate();

        return;
      }

      if (!response.ok) {
        throw new Error(`Status poll failed with ${response.status}`);
      }

      const payload: unknown = await response.json();

      if (controller.signal.aborted || !this.isConnected) {
        return;
      }

      if (!isRunStatusPayload(payload)) {
        throw new Error("Invalid run status payload");
      }

      this.failures = 0;
      this.etag = response.headers.get("ETag") ?? this.etag;
      this.swapContent(payload.html);

      if (payload.inProgress) {
        this.schedule(this.intervalMs());

        return;
      }

      this.deactivate();
    } catch {
      if (controller.signal.aborted || !this.isConnected) {
        return;
      }

      this.failures += 1;

      if (this.failures >= MAX_FAILURES) {
        this.deactivate();

        return;
      }

      const backoff = Math.min(this.intervalMs() * 2 ** this.failures, MAX_BACKOFF_MS);
      this.schedule(backoff);
    } finally {
      if (this.controller === controller) {
        this.controller = null;
      }
    }
  }

  private swapContent(html: string): void {
    const openStepIds = new Set<string>();

    for (const card of this.querySelectorAll<HTMLElement>("[data-step-id]")) {
      const stepId = card.dataset.stepId;
      const details = card.querySelector("details");

      if (stepId && details?.open) {
        openStepIds.add(stepId);
      }
    }

    this.innerHTML = html;

    if (openStepIds.size === 0) {
      return;
    }

    for (const card of this.querySelectorAll<HTMLElement>("[data-step-id]")) {
      const stepId = card.dataset.stepId;
      const details = card.querySelector("details");

      if (stepId && details && openStepIds.has(stepId)) {
        details.open = true;
      }
    }
  }
}

/**
 * Registers the `<pipe-run-poller>` custom element once in the browser.
 */
export function registerRunPoller(): void {
  if (!customElements.get("pipe-run-poller")) {
    customElements.define("pipe-run-poller", PipeRunPoller);
  }
}
