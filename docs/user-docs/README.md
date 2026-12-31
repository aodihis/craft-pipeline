# Pipeline

**Pipeline** is a lightweight workflow automation plugin for Craft CMS 6. Build and manage workflows directly in the Craft control panel using one or more **triggers** followed by an ordered list of **steps**.

## Highlights

- **Visual flow editor:** Build, reorder, pause, resume, and dry-run pipelines right inside Craft CMS.
- **Database-backed storage:** Manage workflows directly in the control panel even when Project Config admin changes are disabled.
- **Built-in & custom triggers:** Entry created, Entry saved, Entry removed, Asset saved, Schedule (one-off, repeat interval, or cron), Manual ("Run now"), plus developer-registered custom triggers.
- **Rich built-in steps:** Flow control (`Continue if`, `Loop start` / `Loop end`, `Delay`, `Run pipeline`), Craft entries & assets (`Find entries`, `Create entry`, `Update entry`, `Delete entry`, `Update asset`), users (`Find users`, `Update user`), AI (`AI text`, `AI image`), integrations (`Transform`, `HTTP request`, `Send email`), and system (`Clear cache`).
- **Live run log & manual retries:** Follow queued, running, and waiting executions live, inspect per-step inputs, outputs, durations, and token usage, and retry failed runs from the start or from the failed step.
- **Craft MCP & AI assistant:** Opt-in integration with Craft's authenticated MCP server and AI assistant to inspect, create, update, delete, and dry-run pipelines and query run history.
- **Safe by default:** Sandboxed one-pass Twig, drafts-by-default entry writes, SSRF protection, active chain tracking, save-time conflict guards, and automatic circuit breakers.
- **Extensible:** Register custom PHP triggers, custom steps, and step lifecycle listeners that integrate with the editor pickers, save-time validation, and Insert data helper.

## Next Steps

- [Requirements](get-started/requirements.md)
- [Installation & Setup](get-started/installation-setup.md)
- [Pipeline Editor](pipelines/pipeline-editor.md)
- [Run Log & Retries](runs/run-log-and-retries.md)
- [MCP & AI Assistant](pipelines/mcp-and-ai.md)
- [Custom Triggers](developers/custom-triggers.md)
- [Custom Steps](developers/custom-steps.md)
