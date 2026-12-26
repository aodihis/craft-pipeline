# Product decisions

What the plugin does and doesn't do, and why. One file per decision, named `NNNN-meaningful-name.md`. Statuses and layout are the same as in [../decision](../decision/README.md): Accepted, Rejected, Deprecated, Superseded.

Each file lists **Affects**: the features, screens and docs it touches.

| #                                           | Decision                                            | Status   |
| :------------------------------------------ | :-------------------------------------------------- | :------- |
| [0001](0001-form-based-editor-in-v1.md)     | Form-based step list, no canvas in v1               | Superseded |
| [0002](0002-no-automatic-retries-in-v1.md)  | No automatic retries in v1                          | Accepted |
| [0003](0003-entry-writes-save-drafts.md)    | Entry writes save drafts by default                 | Accepted |
| [0004](0004-no-branching-or-loops-in-v1.md) | No branching, parallel paths or general loops in v1 | Superseded |
| [0005](0005-flow-canvas-editor.md)          | Flow canvas editor, still a straight line           | Superseded |
| [0006](0006-flow-canvas-pans.md)            | The flow canvas pans and resizes                    | Accepted |
| [0007](0007-several-triggers-per-pipeline.md) | A pipeline can have several triggers              | Accepted |
| [0008](0008-loop-steps.md)                  | Paired loop start and loop end steps                | Accepted |
| [0009](0009-manual-run-retries.md)          | Manual run retries (all or from failed step)        | Accepted |
| [0010](0010-unified-node-handles.md)        | Unified node handles for triggers and steps         | Accepted |
