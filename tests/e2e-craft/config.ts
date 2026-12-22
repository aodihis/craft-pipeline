import { existsSync, readFileSync } from "node:fs";
import { resolve } from "node:path";

/**
 * Configuration for full-stack Craft CMS 6 browser E2E tests.
 */
export interface CraftE2eConfig {
  baseUrl: string;
  cpTrigger: string;
  craftDir: string;
  phpCommand: string;
  username: string;
  password: string;
  sectionHandle: string;
  entryTypeHandle: string;
  summaryFieldHandle: string;
  ckeditor: boolean;
  ckeditorFieldHandle: string;
  httpHost: string;
  httpTestUrl: string;
  agent: boolean;
  agentProvider: string;
  agentModel: string;
  email: boolean;
  mailpitUrl: string;
}

/**
 * Parses key=value pairs from a dotenv file, ignoring comments and blanks.
 */
function parseEnvFile(path: string): Record<string, string> {
  if (!existsSync(path)) {
    return {};
  }

  const values: Record<string, string> = {};

  for (const rawLine of readFileSync(path, "utf8").split(/\r?\n/)) {
    const line = rawLine.trim();

    if (line === "" || line.startsWith("#")) {
      continue;
    }

    const index = line.indexOf("=");

    if (index === -1) {
      continue;
    }

    const key = line.slice(0, index).trim();
    const rawValue = line.slice(index + 1).trim();

    const unquoted =
      (rawValue.startsWith('"') && rawValue.endsWith('"')) ||
      (rawValue.startsWith("'") && rawValue.endsWith("'"))
        ? rawValue.slice(1, -1)
        : rawValue;

    values[key] = unquoted;
  }

  return values;
}

/**
 * Parses a truthy environment flag such as "true" or "1".
 */
function parseBool(value: string): boolean {
  return ["1", "true", "yes", "on"].includes(value.trim().toLowerCase());
}

/**
 * Loads full-stack Craft E2E settings from `.env.e2e` and environment variables.
 */
export function loadCraftE2eConfig(rootDir: string = process.cwd()): CraftE2eConfig {
  const fileValues = parseEnvFile(resolve(rootDir, ".env.e2e"));

  const get = (key: string, fallback = ""): string =>
    process.env[key] ?? fileValues[key] ?? fallback;

  return {
    baseUrl: get("CRAFT_E2E_URL", "http://localhost:8000").replace(/\/+$/, ""),
    cpTrigger: get("CRAFT_E2E_CP_TRIGGER", "admin").replace(/^\/+|\/+$/g, ""),
    craftDir: get("CRAFT_E2E_DIR", ""),
    phpCommand: get("CRAFT_E2E_PHP", "php"),
    username: get("CRAFT_E2E_USERNAME", ""),
    password: get("CRAFT_E2E_PASSWORD", ""),
    sectionHandle: get("CRAFT_E2E_SECTION", "pipelineE2e"),
    entryTypeHandle: get("CRAFT_E2E_ENTRY_TYPE", "pipelineE2eArticle"),
    summaryFieldHandle: get("CRAFT_E2E_SUMMARY_FIELD", "pipelineE2eSummary"),
    ckeditor: parseBool(get("CRAFT_E2E_CKEDITOR", "false")),
    ckeditorFieldHandle: get("CRAFT_E2E_CKEDITOR_FIELD", "pipelineE2eRichText"),
    httpHost: get("CRAFT_E2E_HTTP_HOST", "127.0.0.1"),
    httpTestUrl: get("CRAFT_E2E_HTTP_TEST_URL", ""),
    agent: parseBool(get("CRAFT_E2E_AGENT", "false")),
    agentProvider: get("CRAFT_E2E_AGENT_PROVIDER", ""),
    agentModel: get("CRAFT_E2E_AGENT_MODEL", ""),
    email: parseBool(get("CRAFT_E2E_EMAIL", "false")),
    mailpitUrl: get("CRAFT_E2E_MAILPIT_URL", "").replace(/\/+$/, ""),
  };
}

/**
 * Builds a control panel URL path for the configured CP trigger.
 */
export function cpPath(config: CraftE2eConfig, path: string): string {
  const trimmed = path.replace(/^\/+/, "");

  return `/${config.cpTrigger}/${trimmed}`;
}
