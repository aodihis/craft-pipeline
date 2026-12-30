# Dry Run

Before enabling a pipeline on live content, you can run a **Dry run** from the pipeline editor's action menu to verify Twig expressions, step order, and payloads without causing side effects.

![Dry run preview in the pipeline editor](../.gitbook/assets/dry-run-preview.png)

## What Dry Run Does

Dry run executes the pipeline synchronously against your configured steps and returns a step-by-step preview of what would happen:

| Step type | Behavior during dry run |
| :-------- | :---------------------- |
| **Continue if** | Evaluates the Twig condition normally and stops if false. |
| **Loop start / Loop end** | Evaluates the list and iterates normally (within max iterations). |
| **Delay** | Renders Twig and validates the duration or timestamp against `maxDelaySeconds` **without** suspending the run; subsequent steps continue previewing. |
| **Run pipeline** | Resolves the target pipeline, manual trigger, entry/site IDs, and input, and validates enabled/paused state and chain cycle/depth guards **without** queueing a child run. |
| **Transform** | Renders the Twig template and returns `data`. |
| **Find entries** | Queries entries normally and returns matching `entries`, `ids`, and `count`. |
| **Create entry / Update entry** | Renders mapped fields and returns a preview payload **without** creating or saving entries or drafts. |
| **Find users** | Queries Craft users normally and returns matching `users`, `ids`, and `count`. |
| **Update user** | Validates the target user, group resolution, blocked fields, and admin protection, and returns a preview payload **without** modifying the user. |
| **AI image** | Renders the prompt and target volume/folder/filename **without** calling the image model or saving an asset. |
| **HTTP request** | Renders the method, URL, header names, and body **without** sending the request. |
| **Send email** | Renders recipients, subject, and body **without** sending email. |
| **Clear cache** | Validates allowlisted targets and renders/validates custom cache tags **without** invalidating caches or cleaning compiled directories. |
| **AI text** | **Calls the configured AI model** by default so downstream steps receive realistic output (this consumes tokens). Check **Skip live AI calls** in the dry-run bar (or pass `aiMode: "skip"` via MCP) to preview rendered prompts and instructions without spending tokens. |

> **Tip:** On pipelines with multiple triggers or multi-site Craft installs, you can select which **Trigger** and **Site** to test in the dry-run bar (and in **Run now** for manual triggers). When dry-running a **User created** or **User saved** trigger, you can also enter an optional **User ID** (or pass `--user=<id>` via CLI / `options.userId` via MCP).
