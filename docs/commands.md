# SiteAgent commands and tools

**SiteAgent is experimental. Use it with caution.** Test on a copy of your site first. Back up your files and database before enabling commands that can change or delete content.

The optional News, LISE and MAMS packages contain experimental third-party patches. The official module developers did not provide these patches. **Use at your own risk!**

[Installation](https://github.com/cmsmadesimple/module-site-agent/blob/main/.github/wiki/Installation.md) · [All guides](https://github.com/cmsmadesimple/module-site-agent/tree/main/.github/wiki) · [SiteAgent Wiki](https://github.com/cmsmadesimple/module-site-agent/wiki)

This list shows every native tool and every CMSCLI built-in command that SiteAgent can offer. Administrators set the site-wide limit and customize each active group in **Group permissions**. Users receive the combined commands of their groups with Use SiteAgent, within that limit. Users can narrow their own list under **My commands**. Administrators start with the full site list and can also narrow it for themselves. Accounts without personal selections follow their groups. A saved empty list disables every tool for that account. Commands from other installed modules are discovered at runtime and are not listed here.

Permission is the CMSMS permission that the connected user must hold to run a CMSCLI built-in. Native tools always use the connected user's permissions.

## Authenticated commands for module developers

A discovered command may implement `public function setAuthenticatedUserId(int $uid): void`. SiteAgent verifies the bearer grant, checks `Use SiteAgent` and the site, group and personal selections, then parses the arguments. Immediately before calling `handle()`, it passes the verified CMSMS account ID to this setter.

Keep the ID on the command instance for one invocation. Consume and clear it in `handle()` and check module permissions before reading or changing data. Throw a `DomainException` with a user-safe message to return an MCP tool error. Use the ID for attribution on creation and preserve the original author on edits.

Never take the authenticated identity from a tool argument, a browser session or a default administrator ID. Reject a missing identity for remote operations. Direct CMSCLI runs use the module's own CLI policy. Commands without the setter continue to receive the usual `handle()` call.

To reserve local options for CMSCLI, implement `public function getCliOnlyOptions(): array` and return their option names without leading dashes. SiteAgent omits them from the catalog and rejects them during argument parsing. Commands must also enforce the restriction in their authenticated handler.

On the module class, optionally implement `public function canRunSiteAgentCommand(int $uid, $command, ?array $arguments = null): bool`. Return true only if this account can use the command. During discovery `$arguments` is null. At execution SiteAgent checks again with the supplied arguments and any bound instance. Check object ownership and state in the handler too. Keep this hook read-only. A failed check hides the tool. A provider without the hook keeps the original discovery behavior.

SiteAgent omits options named `file`, `filename` or `path`. For other local options, use `getCliOnlyOptions()`. For trailing optional positional arguments, return their names from `public function getCliOnlyOperands(): array`. A required filesystem operand cannot be skipped. Provide an inline alternative and reject paths inside the remote handler.

On a tool failure, check `isError` and `structuredContent.error` for `code`, `message` and `details`. For page tools, `INVALID_ARGUMENTS` can list missing or unknown field names in `details`. For `REVISION_CONFLICT`, read the latest value and review the change again. A module's safe `DomainException` maps to `REQUEST_REJECTED`. Unexpected failures return `COMMAND_FAILED`. The text response remains available to older clients.

## LISE batches

Use the instance-specific commands when possible. For LISEArticles, prefix the names below with `lisearticles_`. The instance is then fixed. The base LISE commands instead take an `instance` operand. Each command must be selected independently. All require the instance's modify-item permission.

1. Upload images separately if needed. A CoreFilePicker value is relative to the CMS uploads folder, for example `images/blog/launch.webp`.
2. Call `lise-items-import` with `items-json` containing a JSON **string** of 1 to 25 new items, up to 65,536 bytes. Parse the JSON inside the tool's `value`. For example, encode this array as the string:

```json
[
  {
    "title": "Product launch",
    "alias": "product-launch",
    "url": "blog/product-launch",
    "active": false,
    "categories": ["company", 3],
    "create_time": "2024-06-01 09:00:00",
    "modified_time": "2024-06-04 11:15:00",
    "fields": {"summary": "Launch day", "image": "images/blog/launch.webp"}
  }
]
```

3. Review the proposed items and ask for approval. Preview saves a short-lived receipt without creating LISE items. The latest valid preview replaces the previous one for this user and instance. Validation errors identify rows starting at 1. Existing aliases and URLs are rejected. Only the title is mandatory unless the instance requires fields. Items default to inactive. Publishing requires approve-item permission. Use site time and active category IDs or aliases. Fields accept strings for TextInput, TextArea and CoreFilePicker.
4. After approval, repeat the identical `items-json` with `preview-id` set to the returned `preview_id` and `confirm: true` within 15 minutes. LISE validates again and checks the stored rows before committing. Save the returned `item_ids` and `rollback_id`. Updates to existing items are outside this workflow.
5. Check the IDs with `lise-item-view` or call `lise-items-export` for JSON. Without modify-all-item permission, only the user's own items are exported. Pass a non-null `next_after_id` as a string in `after-id` to continue. The export is an article transfer format, not a full database backup.
6. To undo a batch, confirm the affected items with the user, then call `lise-items-rollback` with `rollback-id` and `confirm: true`. The same account needs remove-item permission. Only the last ten batches per account and instance within 24 hours are eligible. If an item or its stored relationships changed, the whole rollback is refused.

Batch writes require InnoDB for LISE items, category relationships and field values. Separately uploaded files, search indexes and external event-handler effects are outside the item transaction. Local CMSCLI file arguments, CSV output and update mode are unavailable to MCP.

## Import commands

These commands are experimental and are marked as such in the Group permissions list. Send import content directly in the tool call. Only the explicit template-file commands below work with a template file on the server. Content is limited to 2 MiB, and the MCP request body to 4 MiB. An administrator must tick the command, and the connected user must hold its permission. Successful tag saves record the target, user and a short content hash in the CMSMS admin log.

| Command | Arguments | Notes |
|---|---|---|
| `udt-import` | `name`, `content`, optional `create`, `preview` | Requires the administrator group and Modify User-defined Tags. Set `preview: true` for a PHP syntax check without saving. Omission or false saves immediately. |
| `template-export`, `gcb-get` | `name` or integer `template_id` | Returns database content, revision, owner, type, originator and editability. GCB commands require generic templates. |
| `template-import`, `gcb-set` | `name` or integer `template_id`, `content`, `expected` | Read first and pass the returned revision as `expected`. Requires Modify Templates. File-backed templates are refused. To create a new generic template, use a new name and `create: true` without `expected`. This also requires Add Templates. |
| `stylesheet-import` | `name`, `content`, `create` (optional) | |
| `design-import` | `content` | Design XML as exported by `design-export`. Also needs the administrator group, Modify Templates and Manage Stylesheets. |
| `event-send` | `name` (`Originator::Event`), `params` (optional) | The event must already exist. Parameter values are strings, numbers or booleans. |
| `template-file-export` | `name` | Writes the template to `assets/templates/`. Fails if the file exists. |
| `template-file-import` | `name` | Reads the template's file in `assets/templates/` back into the database. |

Without `create`, an unknown target is an error. For user-defined tags, send a PHP function body. The PHP tokenizer checks syntax without executing the body. The preview returns `sha256` for the submitted code and `previous_sha256` for the existing version, if any. Saving verifies the stored body and returns `sha256`. A preview does not lock the tag, guarantee runtime safety or create a recovery copy. Export the old code before changing a tag.

## Native tools

Available native tools are selected on a new install except for `pages_delete` and the media tools, which an administrator must enable. The tool list depends on the permissions of the user who installs the module.

| Tool | Description |
|---|---|
| `module_commands` | List selected commands available to this connection. Pass `module` with an exact module name to request its version and MCP input schemas. Use `CMSCLI` for built-ins. Module handlers may still check additional permissions. |
| `pages_get` | Get the page title |
| `pages_update` | Update the page title |
| `settings_get` | Get the site name |
| `settings_update` | Update the site name |
| `pages_list` | List accessible pages in hierarchy order |
| `pages_read` | Read an editable standard page with all its fields, content blocks and revision |
| `pages_edit` | Update any listed field of a page using the revision from pages_read. Send only the fields to change. Moving a page to the root is not supported. |
| `pages_delete` | Permanently delete an editable standard page that has no child pages, using the revision from pages_read. The default page cannot be deleted. |
| `pages_create` | Create a standard page. It is inactive and hidden from menus unless active or show_in_menu is set. Supply an accessible parent unless root creation is permitted. Supply `alias` only when the schema includes it. Otherwise CMSMS handles automatic alias generation. |

### Public media

Each tool requires an explicit selection under **Group permissions → Media**, **Use SiteAgent** and **Use FileManager Advanced**. Under **Media settings**, select allowed folders and extensions. The settings apply to reads and writes. The connected user cannot change these settings through MCP. Only use these folders for public files. A direct URL does not check MAMS membership.

| `area` | Location | Supported extensions |
|---|---|---|
| `images` (default) | `uploads/images/` | jpg, jpeg, png, webp, gif, avif |
| `documents` | `uploads/documents/` | pdf, docx, xlsx, pptx, txt |
| `imports` | `uploads/imports/` | csv, json, xml, txt |

Only images with the original JPEG, PNG and WebP extensions are allowed initially. The legacy uploader always targets images. For the other tools set `area` explicitly when working outside images. Use a relative path such as `blog/header.webp`. SiteAgent can create a missing area on the first write. Nested folders require `media_mkdir`.

For example, to upload a public PDF, enable **documents**, **pdf** and **media_upload**. Send `area` = `documents`, `path` = `guide.pdf` and the file as `data_base64`. Use the returned URL to link to the guide. Uploading data files does not import their contents into the CMS.

Start each name with a letter or digit and use letters, digits, underscores or hyphens before the image extension. Symlinks and parent paths are refused.

| Tool | Arguments and result |
|---|---|
| `media_list` | Optional `directory` and `offset`. Returns up to 100 entries and `next_offset`. |
| `media_info` | `path`. Returns the URL, MIME type, dimensions, byte count and SHA-256 of the stored file. |
| `media_mkdir` | `directory`. Creates one folder under an existing parent. |
| `media_upload` | `path`, `data_base64`, optional `max_edge` in pixels. Re-encodes images and preserves document bytes. Returns stored file metadata. Never overwrites. |
| `media_download` | `path`. Decode each base64 chunk separately. For subsequent calls set `offset` to `next_offset` and `expected` to the first response's `sha256`. Stop at a null offset. |
| `media_move` | `path`, `destination`, `expected`, `confirm: true`. Keeps the format, refuses collisions and leaves page references unchanged. |
| `media_delete` | `path`, `expected`, `confirm: true`. Permanently deletes one file. |
| `media_upload_image` | Original tool. Supply `filename` and `data_base64` for JPEG or PNG up to 45 KiB and four million pixels in the images root. |

For a move or deletion, check references and confirm the exact change with the user. Pass the current `sha256` from `media_info` as `expected`.

Enter a maximum upload size in **Media settings** using KB or MB. For example, 1.5 MB equals 1536 KB. After saving, check the current limit shown beside the field. The lower of this setting and CMS `max_upload_size` applies to input and stored output, up to 2 MB (2 MiB). The API continues to use bytes for transfer offsets and sizes. The legacy uploader also retains its 45 KiB input limit. Image operations allow eight million pixels and at most 16,384 pixels per side. If the administrator sets an automatic resize limit, clients can request a smaller size. The checksum describes the stored file. Reads, moves and deletions have the 2 MiB ceiling. Moves and deletions also require their respective switches in Media settings.

**File requirements**

- Images use GD. Animated GIF uploads are refused. AVIF requires a working Imagick AVIF codec or GD AVIF support.
- PDF checks use PHP `proc_open`, `/usr/bin/pdfinfo` and `/usr/bin/prlimit`. Forms, encryption and detected active content are rejected. PDF validation fails closed if the tools are missing.
- Office checks require PHP ZIP and XMLReader. The package must match its extension. Macros, external relationships, embedded objects and unsupported attachments are refused. Limits are 512 entries, 4 MiB per part and 16 MiB expanded.
- Text formats require UTF-8. Use consistent CSV columns without formulas, JSON objects or arrays and simple XML data without namespaces, DTDs or processing instructions. XML requires XMLReader.
- These checks do not replace malware scanning. Use trusted sources and configure the web server to serve uploads as static files.

For smaller requests, send consecutive chunks of at most 45 KiB each. Base64 encode each chunk separately. Include the same `area`, `path`, `total_bytes`, `source_sha256` of the original file and optional `max_edge` on each call. Begin at byte `offset: 0` and use the returned `next_offset` until the tool returns image metadata. Only one unfinished upload per account is supported. Offset zero replaces it. After 15 minutes of inactivity, restart at zero. This requires private temporary storage and PHP POSIX support.

## CMSCLI commands

Commands marked Default are ticked when the module is installed, provided they are found. Upgrades and existing installs keep their current selection.

| Command | Description | Permission | Default |
|---|---|---|---|
| `about` | Display information about this utility, including installation and basic usage. | View Tag Help | Yes |
| `cache-clear` | Clear the server cache | Modify Site Preferences | No |
| `cmsms-latestversion` | Get the latest released CMSMS version number | Modify Site Preferences | No |
| `config-get` | Get a config variable | Modify Site Preferences | No |
| `config-set` | Set a CMSMS configuration variable | Modify Site Preferences | No |
| `db-dump` | Create a server-side backup with /usr/bin/mysqldump | Manage Backups | No |
| `design-export` | Export a design to XML | Manage Designs | No |
| `design-import` | Import design XML supplied in content | Manage Designs | No |
| `design-list` | List all designs | Manage Designs | Yes |
| `event-list` | List system and module events | Modify Events | No |
| `event-send` | Send (trigger) a system or module event | Modify Events | No |
| `gcb-get` | Get the content of a Global Content Block | Modify Templates | No |
| `gcb-list` | List Global Content Blocks (Core::generic templates) | Modify Templates | No |
| `gcb-set` | Set/update the content of a Global Content Block | Modify Templates | No |
| `group-add` | Add a new admin group | Manage Groups | No |
| `group-del` | Remove an admin group | Manage Groups | No |
| `group-list` | Display a list of admin groups | Manage Groups | No |
| `group-perm-list` | List permissions associated with a group | Manage Groups | No |
| `jobs-list` | List CmsJobManager queued jobs | Manage Jobs | No |
| `jobs-run` | Process pending CmsJobManager jobs | Manage Jobs | No |
| `log-add` | Add an entry to the admin log | Modify Site Preferences | No |
| `log-clear` | Clear admin log entries | Clear Admin Log | No |
| `log-list` | List admin log entries | Modify Site Preferences | No |
| `mail-info` | Display mail configuration | Modify Site Preferences | No |
| `mail-test` | Send a test email | Modify Site Preferences | No |
| `module-activate` | Activate a module | Modify Modules | No |
| `module-deactivate` | Deactivate a module | Modify Modules | No |
| `module-hide` | Hide a module from CMSMS | Modify Modules | No |
| `module-install` | Install a module (supports --forge and --with-deps) | Modify Modules | No |
| `module-list` | List installed modules | Modify Modules | Yes |
| `module-list-hidden` | List modules hidden from CMSMS | Modify Modules | No |
| `module-unhide` | Un-hide a module from CMSMS | Modify Modules | No |
| `module-uninstall` | Uninstall a module (keeps files on disk) | Modify Modules | No |
| `module-upgrade` | Upgrade a module | Modify Modules | No |
| `pref-get` | Get a site preference value | Modify Site Preferences | No |
| `pref-set` | Set a site preference value | Modify Site Preferences | No |
| `route-add` | Add a static route | Modify Site Preferences | No |
| `route-delete` | Delete a static route | Modify Site Preferences | No |
| `route-list` | List custom routes | Modify Site Preferences | No |
| `site-checksum-generate` | Generate a checksum file for use with the site-checksum-verify command. | Modify Site Preferences | No |
| `site-checksum-verify` | Verify the integrity of your CMSMS installation. | Modify Site Preferences | No |
| `site-down` | Set the website as down for maintenance | Modify Site Preferences | No |
| `site-info` | Retrieve CMSMS Version Info | Modify Site Preferences | Yes |
| `site-up` | Set the website as operational | Modify Site Preferences | No |
| `stylesheet-export` | Return stylesheet CSS | Manage Stylesheets | No |
| `stylesheet-import` | Save CSS supplied in content | Manage Stylesheets | No |
| `stylesheet-list` | List all stylesheets | Manage Stylesheets | Yes |
| `template-export` | Read template content and revision | Modify Templates | No |
| `template-file-export` | Export template(s) to file-based editing in assets/templates/ | Modify Templates | No |
| `template-file-import` | Import template(s) from file-based assets/templates/ back into database | Modify Templates | No |
| `template-import` | Save template content with revision checking | Modify Templates | No |
| `template-list` | List all templates | Modify Templates | Yes |
| `udt-export` | Return the source of a user-defined tag | Modify User-defined Tags | No |
| `udt-import` | Check or save a user-defined tag supplied in content | Modify User-defined Tags | No |
| `udt-list` | List User Defined Tags | Modify User-defined Tags | No |
| `user-activate` | Activate a de-activated admin account. | Manage Users | No |
| `user-add` | Create a new admin user | Manage Users | No |
| `user-deactivate` | Deactivate an active admin account. | Manage Users | No |
| `user-del` | Remove an admin user account | Manage Users | No |
| `user-edit` | Edit details for a specific admin account | Manage Users | No |
| `user-group` | Add or remove an admin user from admin groups | Manage Users | No |
| `user-list` | List admin users | Manage Users | No |
| `user-password` | Adjust the password of an admin user | Manage Users | No |
