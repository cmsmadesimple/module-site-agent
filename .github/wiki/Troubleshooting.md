## I can't discover OAuth settings

Copy the exact HTTPS URL from **Connection**. Check from the machine or service running the MCP client. A private hostname, untrusted certificate or redirect to a sign-in page can block discovery. See [[Connection]].

## The built-in db-dump command fails

1. Open **Site Agent → Database settings** as an administrator. Automatic selection prefers `mariadb-dump` over `mysqldump`. For each client PHP checks `/usr/bin`, then `/usr/local/bin` (including DirectAdmin installations), then `/opt/homebrew/bin` on macOS. A saved specific path must remain executable.
2. Select an installed client and click **Test client**. This runs a version check under web PHP without credentials. A working SSH command alone does not establish PHP access. If the check fails, ask your host to check the PHP process account, executable permissions, `open_basedir` and availability of `proc_open` and `proc_close`.
3. Testing leaves the saved choice intact. To pin a working client, select it and save. If the version check succeeds but a dump fails, check database access, client compatibility and private temporary storage. A version check does not connect to the database.
4. Confirm the connected user has **Manage Backups** and the command is enabled. The optional Backups module manages its own backup sets separately.

## A tool is missing

1. Confirm the module is installed, active and upgraded in Module Manager.
2. Check **My commands** under **Site Admin → Site Agent**. Saving an empty list disables all your tools. If a tool is absent from the checkboxes, ask an administrator to check the site-wide limit, your active groups, CMSMS permissions and the correct LISE instance. On 0.6.2, check the shared **MCP commands** list instead.
3. Refresh the client's tool list. Reconnecting with the same account keeps its personal choices.

## A group is missing or a restriction seems ineffective

Only CMSMS Administrators see **Group permissions**, **Media settings**, **Database settings** and **Log settings**. The group selector lists active groups with **Use SiteAgent**. Administrators always start with the site list. Check other eligible groups because their permissions add together. See [[Security]].

## Page creation rejects the alias

If `pages_create` requires `alias` but the field is missing from its properties, the installed version may be affected by [issue #6](https://github.com/cmsmadesimple/module-site-agent/issues/6). Check the release notes for the fix and refresh the tool list after upgrading. Avoid granting full content management just to work around this error. With the fix, omit unavailable fields and supply an accessible parent. See [[Core]].

## A tool is listed but returns an error

- **Permission denied**. Check the account, command selection and module-specific permission. See [[News]] or [[Security]].
- **Page type unsupported**. Check the MAMS version and use `pages_read` and `pages_edit` for a protected page. See [[MAMS]].
- **Revision changed or page locked**. Let the other editor finish. Read again and review the differences before retrying.
- **Import preview expired**. Request a new preview with the same account and instance. Check whether items already exist before repeating a write. See [[LISE]].
- **File rejected**. Check area, extension, actual file type, size limits and destination. See [[Media]].

## Module Manager rejects a companion XML

> [!WARNING]
> The optional News, LISE and MAMS packages distributed with SiteAgent contain **experimental third-party patches**. These patches do **not** come from the modules’ official developers. **Use at your own risk!**

Check the installed version and dependencies against [[Installation]]. CMSMS compares the version inside the XML. Renaming a download cannot override that check. Keep the existing installation intact and investigate the version difference before proceeding.
