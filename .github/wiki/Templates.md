## Which change do you need?

| Goal | Start here |
| --- | --- |
| Change words on one page | Read the content blocks with `pages_read`. Follow [[Core]]. |
| Give one page a different layout | Review its template and design assignments. Use `pages_edit` with the current page revision. |
| Change a layout used by many pages | Read the shared template first and check which pages use it. |
| Change a LISE list or detail view | Choose the correct LISE instance and its own template commands. |

### Design Manager

> Read the database template named “Landing”. Show me the header markup and tell me whether the template is editable. Don't save anything.

Use `template-export` or `gcb-get` with a name or numeric `template_id`. GCB commands apply to generic templates. Check the returned owner, type and revision. Review the complete proposed source before writing.

The experimental `template-import` and `gcb-set` commands require **Modify Templates**. Pass the returned revision as `expected` and supply the full content. If the revision changed, read again. File-backed templates cannot be updated through these database commands.

### LISE

Select the instance's `lise-template-list` and `lise-template-view`. Use `lise-template-edit` only with the instance's options permission and a current `expected` revision. Back up the original source and test both list and detail pages after a change.
