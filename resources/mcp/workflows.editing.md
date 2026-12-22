# Saving changes

Use list_workflows for the current workspace revision. Pass it to create_workflow unless it is null, in which case omit the argument. Choose a unique name of at most 80 characters without path separators. A workspace holds up to 4 MiB.

Use read_workflow by UUID for the saved document or request version "draft". For the public contract alone use validate_workflow with id. Preserve the rest of the document, make the change, validate and call update_workflow with id, revision, document and optionally name. For Save As use create_workflow under a new name.

Every write advances the whole workspace revision, including publication. Never resend stale documents with a fresh revision. Reconcile first. Resolve Studio drafts in Studio before replacement or deletion. Create another workflow before deleting the final tab. See tools.create_workflow and tools.update_workflow for full examples.
