## Work with one list at a time

LISE was written by **@jomorg**.

> [!WARNING]
> The optional LISE package distributed with SiteAgent contains **experimental third-party patches**. These patches do **not** come from the official LISE developer. **Use at your own risk!**

[Download LISE-1.5.8-siteagent.1.xml](https://raw.githubusercontent.com/wiki/cmsmadesimple/module-site-agent/downloads/LISE-1.5.8-siteagent.1.xml) · [[Installation and upgrade notes|Installation]]

Install the optional LISE build described in [[Installation]] if you need these features. A LISE instance is one list, such as **LISEArticles** or **LISEEvents**. Each instance has its own fields, categories and commands.

Follow [[Security]] to enable commands for the instance you intend to use. For example, `lisearticles_lise-item-list` targets LISEArticles. Select individual tools there. The base LISE commands take an explicit `instance` argument and can target different lists. Leave them disabled when access should be limited to a single instance. Check the account’s other groups for overlapping grants.

> Read LISEArticles only. Show me three items, their aliases and categories. Which fields would a new item need? Don't create anything.

## Import two drafts

The command names below use the base names. Use their instance-specific versions when available.

1. Check the categories and required fields first. Use existing active category aliases or IDs. If a field points to an image, upload it separately and use a path relative to uploads, such as `images/blog/launch.webp`.
2. Call `lise-items-import` with `items-json` containing a JSON string. Start with one or two new items. The following example assumes a category with alias `company`.

```json
[
  {"title":"Studio tour","alias":"studio-tour","active":false,"categories":["company"]},
  {"title":"Open day","alias":"open-day","active":false,"categories":["company"]}
]
```

3. Review the preview. It creates no items. Check titles, URLs, categories and visibility. To change the input, request a new preview.
4. After approval, repeat the identical JSON within 15 minutes. Pass the returned `preview_id` as `preview-id` and set `confirm` to true. Only the latest valid preview for this user and instance applies.
5. Save `item_ids` and `rollback_id`. Read the new items with `lise-item-view` to verify the result.

### Migrating a mix of existing and new articles

> Compare my articles with the export from LISEArticles. Show me which are new, which match an existing alias and which to skip. Upload the public images first. Preview only the new items and wait for approval.

Check the MCP tool list (`tools/list`) for commands enabled for your LISE instance and their input fields. Upload images with [[Media]] and use paths relative to uploads. Send the new articles directly to the import command as JSON. No SSH connection, PHP script or server-side input file is required.

For existing articles, save their original values and review each change separately. Call `lise-item-edit` with the item alias or ID and only the fields you intend to change. Check the export again, including dates, URLs and category aliases. Leave skipped items out of both operations. Rollback of the new batch cannot restore separately edited articles or delete uploaded images.

### Limits and recovery

- Import accepts 1 to 25 new items and up to 65,536 bytes of JSON. Existing aliases and URLs are rejected. Optional `create_time` and `modified_time` use site time. Custom fields support string values for TextInput, TextArea and CoreFilePicker.
- Batch operations require the instance's modify-item permission. Publishing also requires approve-item permission. Batch writes require InnoDB for the item, category relationship and field value tables.
- `lise-items-export` returns the user's own items unless they can modify all items. Use `next_after_id` as `after-id` to request the next page.
- To undo a recent batch, review the IDs and get approval. The same account needs remove permission. Pass `rollback-id` and `confirm` set to true to `lise-items-rollback`. Only the last ten batches per instance within 24 hours qualify. Changes to items or relationships can prevent the entire rollback. Uploaded files and external event effects remain.

See [[Templates]] for LISE template changes and [[Security]] before enabling older commands.
