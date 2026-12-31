# Pipeline Editor

The pipeline editor provides a visual flow canvas for building and maintaining workflows directly inside the Craft control panel (**Pipeline → New pipeline** or clicking an existing pipeline).

![Flow canvas editor with triggers and steps](../.gitbook/assets/pipeline-editor.png)

## Canvas & Navigation

A pipeline consists of **one or more triggers** at the start, followed by an **ordered sequence of steps**.

- **Pan & resize:** Drag empty space on the canvas to pan, or drag the bottom corner to resize the canvas area.
- **Edit a node:** Click any trigger or step node to open its configuration in the side drawer.
- **Add steps:** Click the **+** button on any connector to open the searchable step picker.
- **Reorder steps:** Drag step nodes into a new position, use the move buttons inside the side drawer, or use `Alt` + Arrow keys.

![Searchable step picker on the canvas](../.gitbook/assets/step-picker.png)

## Node Handles

Every trigger and step has a **handle** used to reference its data in later steps (for example, `{{ entry_saved.data.entry.title }}` or `{{ transform.data }}`).

- Handles may contain letters, numbers, and underscores (`_`), cannot start with a number, cannot be a reserved word (`loop`, `true`, `false`, `null`), and must be unique across all triggers and steps in the pipeline.
- When you add a trigger or step, Pipeline automatically generates a handle from its type (e.g. `entry_saved`, `entry_saved_2`, `transform`, `transform_2`), and you can customize it in the side drawer.
- Both the editor and the backend enforce handle rules.

## Live Node Validation

Each node on the canvas displays its current readiness state:

- **Ready:** required settings are filled and references are valid.
- **Needs setup:** one or more required settings are missing.
- **Invalid handle:** the handle does not match the allowed pattern or duplicates another trigger or step.
- **Invalid reference:** a Twig expression references a trigger or step handle that does not exist earlier in the pipeline (for example, after reordering steps).

## Actions: Pause, Resume, Run Now & Dry Run

For saved pipelines, the action menu in the editor header lets you:

- **Pause / Resume:** temporarily stop a pipeline from firing on triggers. Paused pipelines display a banner showing the reason (including automatic pauses from [loop safety](../safety/loop-safety.md)) and a **Resume** button.
- **Dry run:** preview execution without writing entries, saving assets, sending emails, or sending HTTP requests. See [Dry Run](dry-run.md).
- **Run now:** queue an immediate live run when the pipeline includes a **Manual** trigger (also available as a play button on the pipeline index).
- **Duplicate:** create a disabled copy of the pipeline so you can iterate safely before enabling it.
- **Export JSON:** download a portable `.pipeline.json` file that replaces environment-specific IDs (sections, entry types, sites, volumes, user groups, and authors) with handles, exports `Run pipeline` targets by pipeline UID (leaving Twig expressions unchanged), and redacts literal HTTP secrets (environment variable references like `$API_TOKEN` are preserved).
- **Delete:** permanently remove the pipeline.

## Importing a Pipeline

From the **Pipelines** index page, expand **Import pipeline JSON** and upload a `.pipeline.json` file. Pipeline resolves section, entry type, site, volume, user group, and author handles—as well as `Run pipeline` targets by UID (falling back to pipeline name)—on the target site and creates the imported pipeline **disabled** so you can review and dry-run it before turning it on.
