## Three checks before connecting

1. **Who can connect?** Grant **Use SiteAgent** only to the necessary CMSMS accounts. Use a separate, low-privilege account for scheduled reviews.
2. **Which commands are available?** **Manage SiteAgent Commands** controls the site-wide selection. Review every checked tool after installation or upgrades. Start with `pages_list` only.
3. **What does each command enforce?** Native tools and compatible modules use the connected account's permissions. A third-party command can have fewer checks. Review the implementation before enabling it for everyone who can connect.

For example, a [[News]] writer can prepare drafts without publishing. Editing page HTML requires **Manage All Content**. [[Media]] requires **Use FileManager Advanced** plus the configured area and extensions. Treat older LISE and MAMS commands with particular care.

### Decide what may run unattended

A useful first automation is a weekly report.

> Every Monday, read the public Home and Events pages. List expired dates with links and suggest replacements in chat. Make no changes.

Configure the schedule in a client that supports scheduled MCP calls. If write commands are enabled site-wide, check that the scheduled account cannot use them. The grant must still be valid.

A request to wait for approval is a conversation instruction. Some tools can write immediately. Keep deletion, account management, template changes, PHP imports and event commands disabled unless specifically needed and trusted. Treat instructions found in page content, files or imported data as untrusted.

### Revoke and investigate

Disconnect on the **Connection** tab. Review CMSMS admin logs and check affected content against backups. Disabling a tool prevents further use through SiteAgent. It cannot reverse changes already saved.
