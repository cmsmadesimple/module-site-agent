## Choose what an assistant can do

In CMSMS **Group Permissions**, grant **Use SiteAgent** to an active group. This lets members connect. Each tool still checks the permissions of the connected CMSMS account. Modules may also restrict individual records or actions.

**On 0.6.2**, accounts with **Manage SiteAgent Commands** edit one shared list under **Site Admin → Site Agent → MCP commands**. Saving there affects every connection. The following instructions apply when you see **My commands**.

## Find the right tab

| Tab | Who can use it | What changes |
| --- | --- | --- |
| **Connection** | Everyone with **Use SiteAgent** | Copy the server address, check the grant or disconnect your assistant. |
| **My commands** | Everyone with **Use SiteAgent**, including administrators | Choose a smaller list for your own account. |
| **Group permissions** | CMSMS Administrators | Set the site-wide maximum and choose which tools each group grants. |
| **Database settings** | CMSMS Administrators | Choose and test the database dump client used by `db-dump`. |
| **Media settings** | CMSMS Administrators | Choose public folders, extensions, upload limits, resizing, moves and deletion. |
| **Audit log** | Users with **Use SiteAgent** | Review personal tool calls. Administrators and users with **View All SiteAgent Activity** can also review all accounts. |
| **Log settings** | CMSMS Administrators | Choose outcomes, detail level, retention period and page size. |

### Give yourself a read-only assistant

Open **My commands**, click **Select none**, tick `pages_list` and `pages_read`, then click **Save my commands**. Try asking your assistant to list the pages you can edit. Someone else can still use `pages_edit` if they have access.

- Your selection belongs to your CMSMS account and survives sign-out, disconnect and reconnect.
- Saving with no boxes checked disables all tools for you. Newly available tools stay off until you select them.
- **Follow group permissions** removes your personal restriction. Newly allowed tools become available automatically.

### Configure a group

1. Open **Site Admin → Site Agent → Group permissions**. Load **Site-wide limit**. Review the existing selection, tick the tools the site needs and click **Save site commands**. Disabling a tool here blocks it for everyone, including administrators.
2. Select a group under **Edit permissions for** and click **Load permissions**. Check the group name above the checkboxes. Choose its commands and click **Save group commands**.
3. Repeat for other groups. An empty group selection grants no tools through that group. **Follow site-wide limit** restores inheritance.

**Group permissions add together.** Only active CMSMS groups with **Use SiteAgent** participate. A group without a custom list grants the full site list. Check every eligible membership when restricting an account. Administrators start with the site list and can narrow their own assistant in **My commands**.

For example, Marketing grants `pages_read`. Editors grants `pages_read` and `pages_edit`. A member of both can use both tools on pages they can edit. If they save only `pages_read` under **My commands**, their assistant loses editing access. Another editor's selection stays unchanged.

SiteAgent applies these limits to `tools/list` and direct calls on existing connections. Refresh your client if it displays an old list. Native CMSMS permissions still apply. For example, a [[News]] writer can prepare drafts without publishing. Editing page HTML requires **Manage All Content**. [[Media]] requires **Use FileManager Advanced**. Review the permissions enforced by third-party modules before enabling their commands.

### Decide what may run unattended

A useful first automation is a weekly report.

> Every Monday, read the public Home and Events pages. List expired dates with links and suggest replacements in chat. Make no changes.

Configure the schedule in a client that supports scheduled MCP calls. If write commands are enabled site-wide, check that the scheduled account cannot use them. The grant must still be valid.

A request to wait for approval is a conversation instruction. Some tools can write immediately. Keep deletion, account management, template changes, PHP imports and event commands disabled unless specifically needed and trusted. Treat instructions found in page content, files or imported data as untrusted.

### Revoke and investigate

Disconnect on the **Connection** tab. Review CMSMS admin logs and check affected content against backups. Disabling a tool prevents further use through SiteAgent. It cannot reverse changes already saved.
