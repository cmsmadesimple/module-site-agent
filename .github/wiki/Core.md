## Review before changing a page

Enable `pages_list` and `pages_read`. Use a page ID to distinguish pages with similar names. Reading a page returns its editable fields, content blocks and a revision.

> Find “Contact us”. Read the page and show me the introduction and the names of the other content blocks. Suggest a shorter opening. Leave the site unchanged.

### Keep the form on the page

Enable `pages_edit` for the change. Review the current source, including any forms, module tags and template includes. A submitted block replaces that block's contents.

> On page 42, replace “Get in touch today” with “Contact our team” in the introduction. Show me the exact change first. Preserve the form, links, module tags and every other block. Wait for my approval.

Use `body_html` for a formatted main block or `content_blocks_html` for named blocks. HTML editing requires **Manage All Content**. Keep the existing markup around the changed words. Plain text fields such as `body_text` are for plain text and can replace formatting. If the source contains unsupported Smarty, stop and use the CMSMS editor.

Send only changed fields with the ID and the revision returned by `pages_read`. If another editor saved or locked the page, read it again and review the new differences. After saving, read back the block and check the rendered page, especially the form.

### Create a draft

> Create a draft called “Holiday hours”. Keep it inactive and hidden from menus. Give me the ID so I can check it in CMSMS.

Use `pages_create` for a standard page. The account needs **Add Pages**. Unless it has **Manage All Content** or **Modify Any Page**, pass a `parent_id` for a page the account can edit that accepts children.

Inspect the `pages_create` schema. If it lists `alias`, supply a unique alias or an empty string for automatic generation. If the editor cannot set an alias, omit the field. With automatic aliases enabled, CMSMS uses the menu text or title. For example, an editor creating a child of page 42 can send the following when the schema omits `alias`.

```json
{"title": "Holiday hours", "parent_id": 42, "body_text": "We close at noon on Friday."}
```

Check the returned alias, parent, template and visibility before publishing. If an older schema requires an alias but omits it from the properties, see [[Troubleshooting]]. See [[MAMS]] for existing protected pages.

`pages_delete` is separately enabled and permanent. It requires a fresh revision and an editable standard page without children. The default page cannot be deleted.
