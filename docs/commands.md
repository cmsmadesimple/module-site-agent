# SiteAgent commands and tools

This list shows every native tool and every CMSCLI built-in command that SiteAgent can offer. An administrator ticks the ones to expose on the MCP commands tab. Commands from other installed modules are discovered at runtime and are not listed here.

Permission is the CMSMS permission that the connected user must hold to run a CMSCLI built-in. Native tools always use the connected user's permissions.

## Authenticated commands for module developers

A discovered command may implement `public function setAuthenticatedUserId(int $uid): void`. SiteAgent verifies the bearer grant, checks `Use SiteAgent` and the administrator's command selection, then parses the arguments. Immediately before calling `handle()`, it passes the verified CMSMS account ID to this setter.

Keep the ID on the command instance for one invocation. Consume and clear it in `handle()` and check module permissions before reading or changing data. Throw a `DomainException` with a user-safe message to return an MCP tool error. Use the ID for attribution on creation and preserve the original author on edits.

Never take the authenticated identity from a tool argument, a browser session or a default administrator ID. Reject a missing identity for remote operations. Direct CMSCLI runs use the module's own CLI policy. Commands without the setter continue to receive the usual `handle()` call.

## Import commands

These commands are experimental and are marked as such in the MCP commands list. They take their content in the tool call. No file, stdin or site manifest is involved. Content is limited to 2 MiB, and the MCP request body to 4 MiB. An administrator must tick the command, and the connected user must hold its permission. Each call is written to the CMSMS admin log with the target and a short content hash.

| Command | Arguments | Notes |
|---|---|---|
| `udt-import` | `name`, `content`, `create` (optional) | PHP source of the tag. Also needs the administrator group. |
| `template-import` | `name`, `content`, `create` (optional) | Creating needs Add Templates. Templates that use a content file are refused. |
| `gcb-set` | `name`, `content`, `create` (optional) | Global content blocks are generic templates. |
| `stylesheet-import` | `name`, `content`, `create` (optional) | |
| `design-import` | `content` | Design XML as exported by `design-export`. Also needs the administrator group, Modify Templates and Manage Stylesheets. |
| `event-send` | `name` (`Originator::Event`), `params` (optional) | The event must already exist. Parameter values are strings, numbers or booleans. |
| `template-file-export` | `name` | Writes the template to `assets/templates/`. Fails if the file exists. |
| `template-file-import` | `name` | Reads the template's file in `assets/templates/` back into the database. |

Without `create`, an unknown target is an error.

## Native tools

Available native tools are selected on a new install except for `pages_delete`, which an administrator must enable. The tool list depends on the permissions of the user who installs the module.

| Tool | Description |
|---|---|
| `module_commands` | Read the CLI commands of installed, active CMSMS modules that an administrator has selected. |
| `pages_get` | Get the page title |
| `pages_update` | Update the page title |
| `settings_get` | Get the site name |
| `settings_update` | Update the site name |
| `pages_list` | List accessible pages in hierarchy order |
| `pages_read` | Read an editable standard page with all its fields, content blocks and revision |
| `pages_edit` | Update any listed field of a page using the revision from pages_read. Send only the fields to change. Moving a page to the root is not supported. |
| `pages_delete` | Permanently delete an editable standard page that has no child pages, using the revision from pages_read. The default page cannot be deleted. |
| `pages_create` | Create a standard page. It is inactive and hidden from menus unless active or show_in_menu is set. Omit parent_id for root if permitted. |

## CMSCLI commands

Commands marked Default are ticked when the module is installed, provided they are found. Upgrades and existing installs keep their current selection.

| Command | Description | Permission | Default |
|---|---|---|---|
| `about` | Display information about this utility, including installation and basic usage. | View Tag Help | Yes |
| `cache-clear` | Clear the server cache | Modify Site Preferences | No |
| `cmsms-latestversion` | Get the latest released CMSMS version number | Modify Site Preferences | No |
| `config-get` | Get a config variable | Modify Site Preferences | No |
| `config-set` | Set a CMSMS configuration variable | Modify Site Preferences | No |
| `db-dump` | Generate a mysql dump of your CMSMS install | Manage Backups | No |
| `design-export` | Export a design to XML | Manage Designs | No |
| `design-import` | Import a design from an XML file | Manage Designs | No |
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
| `stylesheet-export` | Export a stylesheet to stdout or file | Manage Stylesheets | No |
| `stylesheet-import` | Import stylesheet content from file or stdin | Manage Stylesheets | No |
| `stylesheet-list` | List all stylesheets | Manage Stylesheets | Yes |
| `template-export` | Export a template to stdout or file | Modify Templates | No |
| `template-file-export` | Export template(s) to file-based editing in assets/templates/ | Modify Templates | No |
| `template-file-import` | Import template(s) from file-based assets/templates/ back into database | Modify Templates | No |
| `template-import` | Import template content from file or stdin | Modify Templates | No |
| `template-list` | List all templates | Modify Templates | Yes |
| `udt-export` | Export a User Defined Tag to stdout or file | Modify User-defined Tags | No |
| `udt-import` | Import/update a User Defined Tag from file or stdin | Modify User-defined Tags | No |
| `udt-list` | List User Defined Tags | Modify User-defined Tags | No |
| `user-activate` | Activate a de-activated admin account. | Manage Users | No |
| `user-add` | Create a new admin user | Manage Users | No |
| `user-deactivate` | Deactivate an active admin account. | Manage Users | No |
| `user-del` | Remove an admin user account | Manage Users | No |
| `user-edit` | Edit details for a specific admin account | Manage Users | No |
| `user-group` | Add or remove an admin user from admin groups | Manage Users | No |
| `user-list` | List admin users | Manage Users | No |
| `user-password` | Adjust the password of an admin user | Manage Users | No |
