import type { IncomingHttpHeaders, Server } from "node:http";
import { createServer } from "node:http";
import type { AddressInfo } from "node:net";

const TINY_PNG_BASE64 =
  "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==";

/**
 * Recorded HTTP request received by the local E2E dummy server.
 */
export interface RecordedRequest {
  method: string;
  url: string;
  headers: IncomingHttpHeaders;
  body: string;
}

/**
 * Running local HTTP and OpenAI-compatible dummy server for Craft E2E tests.
 */
export interface DummyHttpServer {
  url: (path?: string) => string;
  aiBaseUrl: () => string;
  requests: RecordedRequest[];
  aiTextRequests: RecordedRequest[];
  aiImageRequests: RecordedRequest[];
  reset: () => void;
  close: () => Promise<void>;
}

/**
 * Generates deterministic dummy data conforming to a JSON Schema definition.
 */
function buildDummyValue(schema: unknown, name = "value"): unknown {
  if (!schema || typeof schema !== "object") {
    return `Dummy ${name}`;
  }

  const def = schema as Record<string, unknown>;

  if (Array.isArray(def.enum) && def.enum.length > 0) {
    return def.enum[0];
  }

  switch (def.type) {
    case "object": {
      const properties =
        def.properties && typeof def.properties === "object"
          ? (def.properties as Record<string, unknown>)
          : {};

      const out: Record<string, unknown> = {};

      for (const [key, propSchema] of Object.entries(properties)) {
        out[key] = buildDummyValue(propSchema, key);
      }

      return out;
    }

    case "array":
      return [buildDummyValue(def.items, `${name}_item`)];

    case "integer":
      return typeof def.minimum === "number" ? Math.ceil(def.minimum) : 7;

    case "number":
      return typeof def.minimum === "number" ? def.minimum : 4.5;

    case "boolean":
      return true;

    default:
      return `Dummy AI ${name}`;
  }
}

/**
 * Builds an OpenAI Responses API JSON payload for dummy AI text execution.
 */
function buildDummyTextResponse(rawBody: string): string {
  let parsed: Record<string, unknown> = {};

  try {
    parsed = JSON.parse(rawBody) as Record<string, unknown>;
  } catch {
    parsed = {};
  }

  const model =
    typeof parsed.model === "string" && parsed.model !== "" ? parsed.model : "gpt-4o-mini";

  const textConfig =
    parsed.text && typeof parsed.text === "object"
      ? (parsed.text as Record<string, unknown>)
      : null;

  const format =
    textConfig?.format && typeof textConfig.format === "object"
      ? (textConfig.format as Record<string, unknown>)
      : null;

  let text = "Dummy AI text response";

  if (format?.schema) {
    text = JSON.stringify(buildDummyValue(format.schema, "result"));
  } else if (
    typeof parsed.instructions === "string" &&
    parsed.instructions.toLowerCase().includes("json")
  ) {
    text = JSON.stringify({ headline: "Dummy AI headline", ok: true });
  }

  return JSON.stringify({
    id: "resp_e2e_dummy",
    object: "response",
    status: "completed",
    model,
    output: [
      {
        id: "msg_e2e_dummy",
        type: "message",
        status: "completed",
        role: "assistant",
        content: [{ type: "output_text", text }],
      },
    ],
    usage: {
      input_tokens: 18,
      output_tokens: 24,
    },
  });
}

/**
 * Builds an OpenAI Images API JSON payload with a valid 1x1 PNG image.
 */
function buildDummyImageResponse(): string {
  return JSON.stringify({
    created: Math.floor(Date.now() / 1000),
    data: [{ b64_json: TINY_PNG_BASE64 }],
    usage: {
      input_tokens: 12,
      output_tokens: 48,
    },
  });
}

/**
 * Starts a local JSON HTTP + OpenAI-compatible dummy server bound on all interfaces.
 */
export async function startDummyHttpServer(host: string): Promise<DummyHttpServer> {
  const requests: RecordedRequest[] = [];
  const aiTextRequests: RecordedRequest[] = [];
  const aiImageRequests: RecordedRequest[] = [];

  const server: Server = createServer((req, res) => {
    const chunks: Buffer[] = [];

    req.on("data", (chunk: Buffer) => {
      chunks.push(chunk);
    });

    req.on("end", () => {
      const recorded: RecordedRequest = {
        method: req.method ?? "GET",
        url: req.url ?? "/",
        headers: req.headers,
        body: Buffer.concat(chunks).toString("utf8"),
      };

      if (recorded.url.startsWith("/v1/responses")) {
        aiTextRequests.push(recorded);
        res.writeHead(200, { "Content-Type": "application/json" });
        res.end(buildDummyTextResponse(recorded.body));

        return;
      }

      if (recorded.url.startsWith("/v1/images/generations")) {
        aiImageRequests.push(recorded);
        res.writeHead(200, { "Content-Type": "application/json" });
        res.end(buildDummyImageResponse());

        return;
      }

      requests.push(recorded);

      const payload = JSON.stringify({
        ok: true,
        release: {
          version: "2.4.0",
          notes: "Ready",
        },
        tags: ["craft", "pipeline"],
      });

      res.writeHead(200, { "Content-Type": "application/json" });
      res.end(payload);
    });
  });

  await new Promise<void>((resolveReady, rejectReady) => {
    server.once("error", rejectReady);
    server.listen(0, "0.0.0.0", () => resolveReady());
  });

  const { port } = server.address() as AddressInfo;

  return {
    url: (path = "/release"): string => `http://${host}:${port}${path}`,
    aiBaseUrl: (): string => `http://${host}:${port}/v1`,
    requests,
    aiTextRequests,
    aiImageRequests,
    reset: (): void => {
      requests.length = 0;
      aiTextRequests.length = 0;
      aiImageRequests.length = 0;
    },
    close: (): Promise<void> =>
      new Promise((resolveClose, rejectClose) => {
        server.close((error) => {
          if (error) {
            rejectClose(error);

            return;
          }

          resolveClose();
        });
      }),
  };
}
