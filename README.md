# SiteAgent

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
- `module_commands` shows the command inventory for this connection. Installed, active modules can contribute extra commands. You’ll find these under the module’s name in **MCP commands**, where you can choose which ones to enable.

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

Import commands (design-import, gcb-set, stylesheet-import, 	emplate-import, udt-import) take their content in the tool call, up to 2 MiB, and need the connected user's CMSMS permission. design-import and udt-import also need the administrator group. Database backups stay on the server. For individual descriptions and required permissions, see the [command reference](docs/commands.md).

## Managing access

The site-wide selection controls which tools a connection can use. Page tools and built-in commands also check the connected user’s CMSMS permissions. For commands contributed by other modules, enabling the command authorizes connected users to call it. SiteAgent does not add a per-command permission check for those commands.

A connection lasts 24 hours by default. You can choose from 1 to 720 hours when approving it. To end access early, open **Site Admin → Site Agent → Connection** and choose **Disconnect**. Signing out of CMSMS leaves the connection active. Approving another connection with the same account replaces the previous one.

## License

GNU General Public License, version 2 or later. See [LICENSE](LICENSE).
