import { existsSync, readFileSync } from "node:fs";
import { resolve } from "node:path";

/**
 * AI execution mode for Craft E2E tests.
 */
export type CraftE2eAiMode = "dummy" | "real";

/**
 * Mail verification backend for Craft E2E tests.
 */
export type CraftE2eMailDriver = "mailpit" | "mailtrap";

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
  volumeHandle: string;
  ckeditor: boolean;
  ckeditorFieldHandle: string;
  httpHost: string;
  httpTestUrl: string;
  aiMode: CraftE2eAiMode;
  agentProvider: string;
  agentModel: string;
  imageProvider: string;
  imageModel: string;
  email: boolean;
  mailDriver: CraftE2eMailDriver;
  mailpitUrl: string;
  mailtrapToken: string;
  mailtrapAccountId: string;
  mailtrapInboxId: string;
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
 * Resolves the AI mode from CRAFT_E2E_AI_MODE with legacy CRAFT_E2E_AGENT fallback.
 */
function parseAiMode(rawMode: string, legacyAgentFlag: string): CraftE2eAiMode {
  const normalized = rawMode.trim().toLowerCase();

  if (normalized === "real" || normalized === "dummy") {
    return normalized;
  }

  return parseBool(legacyAgentFlag) ? "real" : "dummy";
}

/**
 * Resolves the mail verification driver from env settings.
 */
function parseMailDriver(
  rawDriver: string,
  mailpitUrl: string,
  mailtrapToken: string,
  mailtrapInboxId: string,
): CraftE2eMailDriver {
  const normalized = rawDriver.trim().toLowerCase();

  if (normalized === "mailtrap" || normalized === "mailpit") {
    return normalized;
  }

  if (mailtrapToken !== "" && mailtrapInboxId !== "" && mailpitUrl === "") {
    return "mailtrap";
  }

  return "mailpit";
}

/**
 * Loads full-stack Craft E2E settings from `.env.e2e` and environment variables.
 */
export function loadCraftE2eConfig(rootDir: string = process.cwd()): CraftE2eConfig {
  const fileValues = parseEnvFile(resolve(rootDir, ".env.e2e"));

  const get = (key: string, fallback = ""): string =>
    process.env[key] ?? fileValues[key] ?? fallback;

  const mailpitUrl = get("CRAFT_E2E_MAILPIT_URL", "").replace(/\/+$/, "");
  const mailtrapToken = get("CRAFT_E2E_MAILTRAP_TOKEN", "");
  const mailtrapAccountId = get("CRAFT_E2E_MAILTRAP_ACCOUNT_ID", "");
  const mailtrapInboxId = get("CRAFT_E2E_MAILTRAP_INBOX_ID", "");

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
    volumeHandle: get("CRAFT_E2E_VOLUME", "pipelineE2eMedia"),
    ckeditor: parseBool(get("CRAFT_E2E_CKEDITOR", "false")),
    ckeditorFieldHandle: get("CRAFT_E2E_CKEDITOR_FIELD", "pipelineE2eRichText"),
    httpHost: get("CRAFT_E2E_HTTP_HOST", "127.0.0.1"),
    httpTestUrl: get("CRAFT_E2E_HTTP_TEST_URL", ""),
    aiMode: parseAiMode(get("CRAFT_E2E_AI_MODE", ""), get("CRAFT_E2E_AGENT", "false")),
    agentProvider: get("CRAFT_E2E_AGENT_PROVIDER", ""),
    agentModel: get("CRAFT_E2E_AGENT_MODEL", ""),
    imageProvider: get("CRAFT_E2E_IMAGE_PROVIDER", ""),
    imageModel: get("CRAFT_E2E_IMAGE_MODEL", ""),
    email: parseBool(get("CRAFT_E2E_EMAIL", "false")),
    mailDriver: parseMailDriver(
      get("CRAFT_E2E_MAIL_DRIVER", ""),
      mailpitUrl,
      mailtrapToken,
      mailtrapInboxId,
    ),
    mailpitUrl,
    mailtrapToken,
    mailtrapAccountId,
    mailtrapInboxId,
  };
}

/**
 * Builds a control panel URL path for the configured CP trigger.
 */
export function cpPath(config: CraftE2eConfig, path: string): string {
  const trimmed = path.replace(/^\/+/, "");

  return `/${config.cpTrigger}/${trimmed}`;
}
