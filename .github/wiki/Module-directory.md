Add commands to SiteAgent by installing the CMS Made Simple modules you need. Each download below is a complete module installer. You can keep your current SiteAgent version.

> [!WARNING]
> The LISE, MAMS and News installers contain experimental SiteAgent patches maintained separately from their upstream releases. Back up your files and database before replacing an installed module. Check [[Installation]] for upgrade compatibility and test on a copy first.

## Download a module

| Module | What you can do | XML installer |
| --- | --- | --- |
| [Backups](#backups) | Create, verify, schedule and restore site backups. | [Backups-1.1.0.xml](https://raw.githubusercontent.com/wiki/cmsmadesimple/module-site-agent/downloads/Backups-1.1.0.xml) |
| [[LISE]] | Manage items in individual lists and import batches. | [LISE-1.5.8-siteagent.1.xml](https://raw.githubusercontent.com/wiki/cmsmadesimple/module-site-agent/downloads/LISE-1.5.8-siteagent.1.xml) |
| [[MAMS]] | Manage member groups, properties and protected pages. | [MAMS-1.2.3-siteagent.1.xml](https://raw.githubusercontent.com/wiki/cmsmadesimple/module-site-agent/downloads/MAMS-1.2.3-siteagent.1.xml) |
| [[News]] | Review articles, edit drafts and publish news. | [News-2.51.15-siteagent.1.xml](https://raw.githubusercontent.com/wiki/cmsmadesimple/module-site-agent/downloads/News-2.51.15-siteagent.1.xml) |

If your browser displays XML, use **Save link as** and keep the `.xml` extension. [Download SHA-256 checksums](https://raw.githubusercontent.com/wiki/cmsmadesimple/module-site-agent/downloads/SHA256SUMS) to verify the installers.

## Connect a module

1. Check the requirements below. Upload the XML in **CMSMS → Module Manager** and confirm the module is active.
2. In **SiteAgent → Group permissions**, enable the commands the group needs. The connected user also needs the module’s own CMSMS permissions. See [[Security]].
3. Review **My commands**, refresh your assistant’s tool list and start with a read-only command.

### Backups

Requires **CmsJobManager 1.0.0** or newer and **Manage Backups**. Start with `backups-list` and `backups-settings-get`. Use `backups-create` for a manual backup and `backups-settings-set` for schedules and retention. Check recent restores with `backups-history-list`.

Both `backups-restore` and `backups-delete` require confirmation and a revision from `backups-verify`. Verify the same components for a restore or the whole set for deletion. SiteAgent’s built-in `db-dump` works independently.

### LISE

Select the commands for the specific LISE instance the account may manage. For example, `lisearticles_lise-item-list` lists items in LISEArticles. See [[LISE]] for instance permissions and imports.

### MAMS

Requires **CMSMSExt 1.5.4** and **SmartyExt 1.0** or newer. Start with `mams-group-list` for groups. Review [[MAMS]] before granting access to member data.

### News

The installer replaces the core News module and includes the article URL fix. Start with `news-list` and **Modify News**. See [[News]] for separate writing and publishing permissions.
