import { spawnSync } from "node:child_process";
import { copyFileSync, existsSync, readFileSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { loadCraftE2eConfig } from "./config.ts";

/**
 * Ensures `.env.e2e` exists by copying `.env.e2e.example` when missing.
 */
function ensureEnvFile(rootDir: string): boolean {
  const envPath = resolve(rootDir, ".env.e2e");
  const examplePath = resolve(rootDir, ".env.e2e.example");

  if (existsSync(envPath)) {
    return false;
  }

  copyFileSync(examplePath, envPath);

  return true;
}

/**
 * Updates fixture handle keys in `.env.e2e` to match the imported default schema.
 */
function syncDefaultHandles(rootDir: string, schemaPath: string): void {
  const envPath = resolve(rootDir, ".env.e2e");

  const schema = JSON.parse(readFileSync(schemaPath, "utf8")) as {
    section: { handle: string };
    entryType: { handle: string };
    volume?: { handle: string };
    fields: Array<{ handle: string; type: string }>;
  };

  const summary = schema.fields.find((field) => field.type === "plainText")?.handle ?? "";
  const ckeditor = schema.fields.find((field) => field.type === "ckeditor")?.handle ?? "";

  const updates: Record<string, string> = {
    CRAFT_E2E_SECTION: schema.section.handle,
    CRAFT_E2E_ENTRY_TYPE: schema.entryType.handle,
    CRAFT_E2E_SUMMARY_FIELD: summary,
    CRAFT_E2E_CKEDITOR_FIELD: ckeditor,
  };

  if (schema.volume) {
    updates.CRAFT_E2E_VOLUME = schema.volume.handle;
  }

  const lines = readFileSync(envPath, "utf8").split(/\r?\n/);
  const seen = new Set<string>();

  const updated = lines.map((line) => {
    const match = /^([A-Z0-9_]+)=/.exec(line.trim());

    if (!match || !(match[1] in updates)) {
      return line;
    }

    seen.add(match[1]);

    return `${match[1]}=${updates[match[1]]}`;
  });

  for (const [key, value] of Object.entries(updates)) {
    if (!seen.has(key)) {
      updated.push(`${key}=${value}`);
    }
  }

  writeFileSync(envPath, updated.join("\n"));
}

/**
 * Generates `.env.e2e` and imports or cleans up the default Craft 6 E2E schema.
 */
function main(): void {
  const rootDir = process.cwd();
  const args = process.argv.slice(2);
  const cleanup = args.includes("--cleanup");
  const initOnly = args.includes("--init-only");
  const schemaPath = resolve(rootDir, "tests/e2e-craft/fixtures/craft-schema.json");
  const phpScript = resolve(rootDir, "tests/e2e-craft/setup-craft.php");

  const created = ensureEnvFile(rootDir);

  if (created) {
    console.log("Created .env.e2e from .env.e2e.example.");
  }

  if (initOnly) {
    console.log("Edit .env.e2e with your Craft URL, directory, and admin credentials.");

    return;
  }

  const config = loadCraftE2eConfig(rootDir);

  if (!config.craftDir) {
    console.error("Set CRAFT_E2E_DIR in .env.e2e to your local Craft CMS 6 project path.");
    process.exit(1);
  }

  const craftDir = resolve(rootDir, config.craftDir);

  if (!existsSync(craftDir)) {
    console.error(`Craft 6 project directory not found: ${craftDir}`);
    process.exit(1);
  }

  const phpParts = config.phpCommand.split(/\s+/).filter(Boolean);
  const [command, ...prefixArgs] = phpParts;

  if (!command) {
    console.error("Set CRAFT_E2E_PHP in .env.e2e (e.g. php or ddev php).");
    process.exit(1);
  }

  const phpSource = readFileSync(phpScript, "utf8");
  const encodedSchema = Buffer.from(readFileSync(schemaPath, "utf8"), "utf8").toString("base64");
  const scriptArgs = [...prefixArgs, "--", encodedSchema];

  if (config.ckeditor) {
    scriptArgs.push("--ckeditor");
  }

  if (cleanup) {
    scriptArgs.push("--cleanup");
  }

  const result = spawnSync(command, scriptArgs, {
    cwd: craftDir,
    input: phpSource,
    stdio: ["pipe", "inherit", "inherit"],
  });

  if (result.error) {
    console.error(`Failed to run "${command}": ${result.error.message}`);
    process.exit(1);
  }

  if (result.status !== 0) {
    process.exit(result.status ?? 1);
  }

  if (!cleanup) {
    syncDefaultHandles(rootDir, schemaPath);
    console.log("Synced default fixture handles into .env.e2e.");
  }
}

main();
