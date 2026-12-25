# Dry Run

Before enabling a pipeline on live content, you can run a **Dry run** from the pipeline editor's action menu to verify Twig expressions, step order, and payloads without causing side effects.

![Dry run preview in the pipeline editor](../.gitbook/assets/dry-run-preview.png)

## What Dry Run Does

Dry run executes the pipeline synchronously against your configured steps and returns a step-by-step preview of what would happen:

| Step type | Behavior during dry run |
| :-------- | :---------------------- |
| **Continue if** | Evaluates the Twig condition normally and stops if false. |
| **Loop start / Loop end** | Evaluates the list and iterates normally (within max iterations). |
| **Transform** | Renders the Twig template and returns `value`. |
| **Find entries** | Queries entries normally and returns matching `entries`, `ids`, and `count`. |
| **Create entry / Update entry** | Renders mapped fields and returns a preview payload **without** creating or saving entries or drafts. |
| **AI image** | Renders the prompt and target volume/folder/filename **without** calling the image model or saving an asset. |
| **HTTP request** | Renders the method, URL, header names, and body **without** sending the request. |
| **Send email** | Renders recipients, subject, and body **without** sending email. |
| **AI text** | **Calls the configured AI model** so downstream steps receive realistic output. This **does consume tokens**. |

> **Warning:** **AI text** steps still invoke the configured `laravel/ai` provider during a dry run and consume tokens.
