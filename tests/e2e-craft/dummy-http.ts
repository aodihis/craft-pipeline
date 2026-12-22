import type { IncomingHttpHeaders, Server } from "node:http";
import { createServer } from "node:http";
import type { AddressInfo } from "node:net";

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
 * Running local HTTP server for Craft E2E HTTP step tests.
 */
export interface DummyHttpServer {
  url: (path?: string) => string;
  requests: RecordedRequest[];
  reset: () => void;
  close: () => Promise<void>;
}

/**
 * Starts a local JSON HTTP server bound on all interfaces so Craft or DDEV can reach it.
 */
export async function startDummyHttpServer(host: string): Promise<DummyHttpServer> {
  const requests: RecordedRequest[] = [];

  const server: Server = createServer((req, res) => {
    const chunks: Buffer[] = [];

    req.on("data", (chunk: Buffer) => {
      chunks.push(chunk);
    });

    req.on("end", () => {
      requests.push({
        method: req.method ?? "GET",
        url: req.url ?? "/",
        headers: req.headers,
        body: Buffer.concat(chunks).toString("utf8"),
      });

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
    requests,
    reset: (): void => {
      requests.length = 0;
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
