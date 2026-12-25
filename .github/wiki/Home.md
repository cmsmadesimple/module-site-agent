# SiteAgent for CMS Made Simple

Connect an AI assistant to your CMS Made Simple site. You can start by asking which pages mention an old event, then review suggested edits in chat before changing anything.

> [!WARNING]
> **SiteAgent is experimental. Use it with caution.**
>
> The optional News, LISE and MAMS packages distributed with SiteAgent contain **experimental third-party patches**. These patches do **not** come from the modules’ official developers. **Use at your own risk!**

**New here?** Follow [[Installation]], then [[Connection]]. With **My commands**, you can limit your own assistant. In 0.6.2, **MCP commands** changes access for the entire site. Check [[Security]] before saving.

For a first test, use an account that can list pages and try this request.

> List the pages I can access in site order. Include their IDs and titles. Make no changes.

## Getting started

| Page | What you'll learn |
| --- | --- |
| [[Installation]] | Choose the right XML, install SiteAgent and set up a first account. |
| [[Connection]] | Connect over OAuth, check the tools your assistant sees and disconnect. |
| [[Security]] | Choose personal tools, set group permissions and check the site-wide limit. |
| [[Audit log]] | See who ran a command, what it targeted and whether it succeeded. |

## Working with content

| Page | What you can do |
| --- | --- |
| [[Core]] | Review pages, create drafts and update text without losing forms or other content blocks. |
| [[News]] | Choose the News companion, set permissions and publish drafts with working URLs. |
| [[Media]] | Choose upload limits, upload public images or documents and check the returned links. |
| [[Templates]] | Tell a page's template assignment from an edit to a shared template. |

## Optional modules

[Browse the module directory](https://github.com/cmsmadesimple/module-site-agent/wiki/Module-directory) for Backups, LISE, MAMS and News installers, requirements and setup instructions.

| Page | What you can do |
| --- | --- |
| [[LISE]] | Choose an instance, preview a batch of items, check categories and undo a recent import. |
| [[MAMS]] | Edit members-only pages while keeping their access rules intact. |

## For module developers

- [[Your first SiteAgent command|Developers]]
  Add a read-only command to an existing module and use the authenticated CMSMS account.
- [[Arguments and permissions|Command-arguments]]
  Define tool inputs, restrict local options and protect changes to records.
- [[Testing your commands|Testing-commands]]
  Check an MCP request with two accounts and verify that disabled commands stay inaccessible.

## Help and reference

- [[Troubleshooting]] covers missing tools, expired access and rejected changes.
- [Command reference](https://github.com/cmsmadesimple/module-site-agent/blob/main/docs/commands.md) lists built-in tools, arguments and the authentication contract for developers.
- [Release downloads](https://github.com/cmsmadesimple/module-site-agent/releases) include the SiteAgent installer.
