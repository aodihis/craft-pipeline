# Steps Overview

Steps run sequentially from top to bottom after a trigger fires. The first error stops the run and marks it as failed.

## Built-in Steps & Outputs

Each step returns a structured output object that later steps can reference via `{{ <handle>.data.<key> }}`.

| Group | Step | Output keys |
| :---- | :--- | :---------- |
| **Logic** | [Continue if](flow-control.md#continue-if) | `passed` |
| **Logic** | [Loop start](flow-control.md#loop-start--loop-end) | `items`, `count` |
| **Logic** | [Loop end](flow-control.md#loop-start--loop-end) | `iterations`, `skipped` |
| **Logic** | [Delay](flow-control.md#delay) | `seconds`, `resumeAt`, `delayed`, `resumedAt`, `note` |
| **Logic** | [Run pipeline](flow-control.md#run-pipeline) | `pipelineId`, `pipelineName`, `triggerHandle`, `runId`, `status`, `dispatched` |
| **Logic** | [Transform](data-and-messaging.md#transform) | Direct on `data` (`<handle>.data` for text/arrays, `<handle>.data.<key>` for JSON objects) |
| **Entries** | [Find entries](entries.md#find-entries) | `entries`, `ids`, `count` |
| **Entries** | [Create entry](entries.md#create-entry) | `entryId`, `draftId` |
| **Entries** | [Update entry](entries.md#update-entry) | `entryId`, `draftId` (or `entryIds`, `draftIds`, `count`, `results` when updating multiple entries) |
| **Users** | [Find users](users.md#find-users) | `users`, `ids`, `count` |
| **Users** | [Update user](users.md#update-user) | `userId`, `username`, `email`, `fullName`, `status`, `groups` |
| **AI** | [AI text](ai.md#ai-text) | `text` (plus `json` in JSON mode, or declared schema fields) |
| **AI** | [AI image](ai.md#ai-image) | `assetId`, `filename`, `volume`, `folder`, `url` |
| **Data & Messaging** | [HTTP request](data-and-messaging.md#http-request) | `status`, `body` |
| **Data & Messaging** | [Send email](data-and-messaging.md#send-email) | `to`, `cc`, `bcc`, `subject`, `sent` |
| **System** | [Clear cache](system.md#clear-cache) | `targets`, `tags`, `cleared` |

Need something specific to your project? See [Custom Steps](../developers/custom-steps.md) to register your own PHP steps.
