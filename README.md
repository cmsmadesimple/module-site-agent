# SiteAgent

**SiteAgent is experimental. Use it with caution.** Test on a copy of your site first. Back up your files and database before enabling commands that can change or delete content.

The optional News, LISE and MAMS packages contain experimental third-party patches. The official module developers did not provide these patches. **Use at your own risk!**

[Installation](https://github.com/cmsmadesimple/module-site-agent/blob/main/.github/wiki/Installation.md) · [All guides](https://github.com/cmsmadesimple/module-site-agent/tree/main/.github/wiki) · [SiteAgent Wiki](https://github.com/cmsmadesimple/module-site-agent/wiki)

Ask your AI assistant what’s on your CMS Made Simple site. With SiteAgent you can list pages, read a draft, or ask for a new page that stays out of the menu while you review it. You choose which tools the assistant can use on your site.

SiteAgent connects your CMSMS account to an assistant that supports the Model Context Protocol (MCP) and OAuth sign-in. The module includes its built-in commands. There’s no separate CMSCLI installation step.

## Try it with a page list

1. **Install SiteAgent.** In the CMSMS Module Manager, upload the SiteAgent release XML and finish installation.
2. **Give your group access.** In **Group Permissions**, grant **Use SiteAgent** to the group whose members will connect. Grant **Manage SiteAgent Commands** to the group responsible for choosing tools for the site.
3. **Choose a first tool.** Open **Site Admin → Site Agent → MCP commands**, select `pages_list`, and save. For a read-only first session, leave just that tool selected. This selection applies site-wide.
4. **Connect your assistant.** Copy the HTTPS address from the **Connection** tab. In your assistant, add a custom MCP server named **SiteAgent**, paste the address, and choose **OAuth**. The assistant must be able to reach that address.
5. **Approve and try it.** Follow the sign-in link, sign in with your CMSMS account, choose how long to allow access, and approve. Return to your assistant and ask:

> Use SiteAgent to list the pages I can access. Show me their titles in site order.

You should see page titles from your own site. If the tool is missing, check that you saved the command selection and that the connected account can access pages. See the [illustrated quick start](docs/quick-start.html) for client-specific steps.

![Adding SiteAgent as a custom MCP server in ChatGPT](assets/images/promo_1.png)

## Try these requests in ChatGPT

Ask in your own words. The command names below are the tools to enable in **Site Admin → Site Agent → MCP commands**.

**Get a second pair of eyes on a page** (`pages_list`, `pages_read`)

> Find our About page and read the introduction. What would a first-time visitor learn about us? Suggest a clearer opening paragraph here in chat so I can compare the two.

**Prepare a draft for review** (`pages_create`)

> Create a draft page called “Summer opening hours”. Use these hours in the body: Monday to Friday, 9 am to 5 pm. Keep the page inactive and hidden from menus. Tell me the page ID so I can review it in CMSMS.

**Help a new site maintainer get oriented** (`site-info`, `module-list`)

> Which version of CMS Made Simple are we running, and which modules are installed? Give me a short handover note with the version and module list.

### Things you can automate

Use these as task instructions in a client or scheduler that can call your SiteAgent connection during a scheduled run. The scheduler sets the timing. SiteAgent supplies the site data. Each run needs a valid connection, so renew access when the grant expires.

**Monday content review** (`pages_list`, `pages_read`)

> Every Monday at 9 am, read our Home, Events, and Contact pages. Look for dates that have passed but are still described as upcoming. Give me the page title, the exact wording, and a suggested edit for each match. Keep the suggestions in the report. If you couldn’t read a page, name it so I can check it myself.

**Monthly CMS version check** (`site-info`, `cmsms-latestversion`)

> On the first working day of each month, compare our installed CMS Made Simple version with the latest release. Report both version numbers and tell me whether there’s a newer release to review.

## Available tools and commands

### Pages and site settings

- `pages_list` lists accessible pages in site order. `pages_read` reads an editable standard page, including its fields, content blocks, and current revision.
- `pages_create` creates a standard page. New pages start inactive and hidden from menus unless requested otherwise.
- `pages_edit` updates selected fields using the revision from `pages_read`. For a title alone, use `pages_get` to read it and `pages_update` to change it.
- `pages_delete` permanently deletes an editable standard page with no children. It requires the current revision, excludes the default page, and is switched off on a new install.
- `settings_get` reads the site name. `settings_update` changes it.
- With the optional News, LISE and MAMS patches, SiteAgent checks module permissions when listing and running commands. A specific record or action may need additional rights. Other modules can adopt the same [permission checks](docs/commands.md#authenticated-commands-for-module-developers).
- `module_commands` shows the command inventory for this connection. Pass a module name such as `LISEArticles` in `module` to see its version and the exact MCP arguments for its enabled commands. Installed, active modules can contribute extra commands. You’ll find these under the module’s name in **MCP commands**, where you can choose which ones to enable.

### Import a batch of LISE articles

Enable the import, export and rollback commands for the specific LISE instance under **MCP commands**. For example, the import tool for LISEArticles is `lisearticles_lise-items-import`.

> Preview these articles in LISEArticles as drafts. Preserve the original dates, category aliases and image references. Show me any duplicate aliases or URLs and wait for my approval before creating anything.

After reviewing the preview, approve that batch and ask for an export to check the saved items. The [LISE batch reference](docs/commands.md#lise-batches) covers limits and how to undo an unchanged import.

For a migration, upload the public images with `media_upload` and give LISE an inline `items-json` string. No SSH login or server-side import script is needed. Preview new items together, leave skipped articles out and use `lise-item-edit` separately for existing articles. Batch rollback covers only the new items.

### Public media

Enable individual tools under **MCP commands → Media** for users with **Use FileManager Advanced**. They start switched off. In **Media settings**, choose folders, extensions, maximum upload size, automatic image resizing and whether moves and deletions are allowed.

JPEG, PNG and WebP are the initial formats. You can also enable static GIF, AVIF, PDF, DOCX, XLSX, PPTX, CSV, JSON, XML and TXT. Use these folders only for public files.

> Upload this WebP to the blog folder, resize it to fit within 1200 pixels, then give me the URL and dimensions. Leave existing files and pages alone.

Use `media_list`, `media_info` and `media_download` to inspect files. Use `media_mkdir` and `media_upload` for new files. The [media reference](docs/commands.md#public-media) covers upload limits, the original `media_upload_image` tool, and the separate `media_move` and `media_delete` permissions. Moving or deleting a file can break existing links.

> Upload the attached PDF to the documents folder as guide.pdf. Give me the public link and file size. Leave existing files untouched.

### Site administration

On a new install, the built-in commands selected by default are `about`, `site-info`, `module-list`, `template-list`, `stylesheet-list`, and `design-list` when available. The full built-in list is grouped below.

- **Site information and maintenance**  `about`, `cache-clear`, `cmsms-latestversion`, `site-checksum-generate`, `site-checksum-verify`, `site-down`, `site-info`, `site-up`.
- **Configuration and preferences**  `config-get`, `config-set`, `pref-get`, `pref-set`.
- **Modules**  `module-activate`, `module-deactivate`, `module-hide`, `module-install`, `module-list`, `module-list-hidden`, `module-unhide`, `module-uninstall`, `module-upgrade`.
- **Designs, templates and stylesheets**  `design-export`, `design-import`, `design-list`, `stylesheet-export`, `stylesheet-import`, `stylesheet-list`, `template-export`, `template-file-export`, `template-file-import`, `template-import`, `template-list`.
- **Global content blocks and user-defined tags**  `gcb-get`, `gcb-list`, `gcb-set`, `udt-export`, `udt-import`, `udt-list`.
- **Users and groups**  `group-add`, `group-del`, `group-list`, `group-perm-list`, `user-activate`, `user-add`, `user-deactivate`, `user-del`, `user-edit`, `user-group`, `user-list`, `user-password`.
- **Routes and events**  `event-list`, `event-send`, `route-add`, `route-delete`, `route-list`.
- **Jobs, logs, mail and backups**  `db-dump`, `jobs-list`, `jobs-run`, `log-add`, `log-clear`, `log-list`, `mail-info`, `mail-test`.

Import commands (design-import, gcb-set, stylesheet-import, template-import, udt-import) take their content in the tool call, up to 2 MiB, and need the connected user's CMSMS permission. design-import and udt-import also need the administrator group. For `udt-import`, send `preview: true` to check PHP syntax without saving or executing the code. Review it before saving. Database backups use the server's `mysqldump` utility and stay on the server. For individual descriptions and required permissions, see the [command reference](docs/commands.md).

To edit a Design Manager template or global content block, read it with `template-export` or `gcb-get` by name or ID. Pass its `revision` as `expected` when saving. If the revision is stale, read the current content and review the changes before retrying.

## Managing access

The site-wide selection controls which tools a connection can use. Page tools and built-in commands also check the connected user’s CMSMS permissions. For commands contributed by other modules, enabling the command authorizes connected users to call it. SiteAgent does not add a per-command permission check for those commands.

A connection lasts 24 hours by default. You can choose from 1 to 720 hours when approving it. To end access early, open **Site Admin → Site Agent → Connection** and choose **Disconnect**. Signing out of CMSMS leaves the connection active. Approving another connection with the same account replaces the previous one.

## License

GNU General Public License, version 2 or later. See [LICENSE](LICENSE).
