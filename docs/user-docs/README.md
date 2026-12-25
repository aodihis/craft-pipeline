# Craft Pipeline

**Craft Pipeline** is a lightweight workflow automation plugin for Craft CMS 6. Build and manage workflows directly in the Craft control panel using one or more **triggers** followed by an ordered list of **steps**.

## Highlights

- **Visual flow editor:** Build, reorder, pause, and dry-run pipelines right inside Craft CMS.
- **Five trigger types:** Entry created, Entry saved, Entry removed, Schedule, and Manual.
- **Rich built-in steps:** Flow control (`Continue if`, `Loop start` / `Loop end`), Craft entries (`Find entries`, `Create entry`, `Update entry`), AI (`AI text`, `AI image`), and integrations (`Transform`, `HTTP request`, `Send email`).
- **Safe by default:** Sandboxed Twig, drafts-by-default entry writes, active chain tracking, save-time conflict guards, and automatic circuit breakers.
- **Extensible:** Register custom PHP steps that integrate seamlessly with the step picker and Insert data helper.

## Next Steps

- [Requirements](get-started/requirements.md)
- [Installation & Setup](get-started/installation-setup.md)
- [Pipeline Editor](pipelines/pipeline-editor.md)
- [Custom Steps](developers/custom-steps.md)
