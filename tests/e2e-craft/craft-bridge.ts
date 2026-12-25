import { spawn } from "node:child_process";
import { existsSync, readFileSync } from "node:fs";
import { resolve } from "node:path";
import type { CraftE2eConfig } from "./config.ts";

/**
 * Serialized run step returned by craft-bridge.php.
 */
export interface CraftRunStepRecord {
  handle: string;
  status: string;
  output: Record<string, unknown> | null;
  error: string | null;
  tokens: number | null;
}

/**
 * Serialized pipeline run returned by craft-bridge.php.
 */
export interface CraftRunRecord {
  id: number;
  pipelineId: number;
  triggerType: string | null;
  status: string;
  dryRun: boolean;
  entryId: number | null;
  error: string | null;
  steps: CraftRunStepRecord[];
}

/**
 * Serialized Craft entry returned by craft-bridge.php.
 */
export interface CraftEntryRecord {
  id: number;
  title: string;
  enabled: boolean;
  isDraft: boolean;
  draftId: number | null;
  sectionId: number | null;
  fields: Record<string, unknown>;
}

/**
 * Serialized Craft asset returned by craft-bridge.php.
 */
export interface CraftAssetRecord {
  id: number;
  filename: string;
  volume: string;
  folder: string;
  mimeType: string | null;
  size: number | null;
  fileExists: boolean;
}

/**
 * Executes an action asynchronously against the local Craft CMS 6 project via craft-bridge.php.
 */
export function runCraftBridge<T>(
  config: CraftE2eConfig,
  action: string,
  params: Record<string, unknown> = {},
  dummyAiUrl = "",
): Promise<T> {
  const rootDir = process.cwd();
  const craftDir = resolve(rootDir, config.craftDir);

  if (!config.craftDir || !existsSync(craftDir)) {
    return Promise.reject(new Error(`Craft 6 project directory not found: ${craftDir}`));
  }

  const phpParts = config.phpCommand.split(/\s+/).filter(Boolean);
  const [command, ...prefixArgs] = phpParts;

  if (!command) {
    return Promise.reject(new Error("CRAFT_E2E_PHP is not configured."));
  }

  const phpScript = resolve(rootDir, "tests/e2e-craft/craft-bridge.php");
  const phpSource = readFileSync(phpScript, "utf8");

  const encodedPayload = Buffer.from(
    JSON.stringify({ action, params, dummyAiUrl }),
    "utf8",
  ).toString("base64");

  return new Promise<T>((resolvePromise, rejectPromise) => {
    const child = spawn(command, [...prefixArgs, "--", encodedPayload], {
      cwd: craftDir,
      stdio: ["pipe", "pipe", "pipe"],
    });

    const stdoutChunks: Buffer[] = [];
    const stderrChunks: Buffer[] = [];

    child.stdout.on("data", (chunk: Buffer) => {
      stdoutChunks.push(chunk);
    });

    child.stderr.on("data", (chunk: Buffer) => {
      stderrChunks.push(chunk);
    });

    child.once("error", (error) => {
      rejectPromise(new Error(`craft-bridge failed to spawn "${command}": ${error.message}`));
    });

    child.once("close", (code) => {
      const stdout = Buffer.concat(stdoutChunks).toString("utf8");
      const stderr = Buffer.concat(stderrChunks).toString("utf8");

      if (code !== 0) {
        rejectPromise(
          new Error(`craft-bridge (${action}) exited with code ${code}:\n${stderr || stdout}`),
        );

        return;
      }

      const marker = "__CRAFT_BRIDGE_JSON__";
      const index = stdout.lastIndexOf(marker);

      if (index === -1) {
        rejectPromise(new Error(`craft-bridge (${action}) returned no JSON payload:\n${stdout}`));

        return;
      }

      const jsonText = stdout.slice(index + marker.length).trim();

      try {
        resolvePromise(JSON.parse(jsonText) as T);
      } catch (error) {
        rejectPromise(error instanceof Error ? error : new Error(String(error)));
      }
    });

    child.stdin.on("error", () => {});
    child.stdin.write(phpSource);
    child.stdin.end();
  });
}
