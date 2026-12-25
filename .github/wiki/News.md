## Choose a News build

> [!WARNING]
> The optional News package distributed with SiteAgent contains **experimental third-party patches**. These patches do **not** come from the official News developer. **Use at your own risk!**

[Download News-2.51.15-siteagent.1.xml](https://raw.githubusercontent.com/wiki/cmsmadesimple/module-site-agent/downloads/News-2.51.15-siteagent.1.xml) · [[Installation and upgrade notes|Installation]]

News is a core CMSMS module. Check the version and commands in Module Manager and SiteAgent first. If your installation already has authenticated News commands and the publishing fix below, keep it.

The optional `News-2.51.15-siteagent.1.xml` companion is a full News module based on upstream 2.51.14. It includes the CMSMS permission checks and a fix for published articles that returned a 404 at their existing URL. Back up the module directory and database and test on a copy before upgrading. See [[Installation]]. Check compatibility again after a CMSMS core upgrade.

## Give writers and publishers different roles

News supplies its own commands. Follow [[Security]] to make the required tools available to each team. For example, writers might need `news-create` and `news-edit` while the deletion tool stays off. News still checks the permissions below.

| Task | News commands | CMSMS permissions |
| --- | --- | --- |
| Read articles, categories and field definitions | `news-list`, `news-category-list`, `news-fielddef-list` | Modify News |
| Create or edit drafts | `news-create`, `news-edit` | Modify News |
| Publish or edit published articles | `news-create`, `news-edit` | Modify News and Approve News |
| Delete an article | `news-delete` | Delete News |
| Maintain categories | `news-category-create`, `news-category-edit`, `news-category-delete` | Modify Site Preferences |
| Maintain field definitions | `news-fielddef-create`, `news-fielddef-edit`, `news-fielddef-delete` | Modify Site Preferences |

### Try a draft

> List our News categories. Suggest a category for a short announcement about the library reopening on Monday. Show me the headline and summary before creating a draft.

After you approve the copy, ask for a draft and its article ID. Check the status and author in News. The connected CMSMS user is the creator. Editing or approving keeps the original author.

A writer who cannot publish should leave the article in draft for an approver. Enabling a command site-wide does not grant the News permissions. See [[Security]].

### Publish and check the URL

> Publish draft 42 using its current URL. Keep the author and content unchanged. Open the public link and confirm that it shows the article.

An approver can use `news-edit` with `article` set to the article ID and `status` set to `published`. The News companion registers the URL even when the draft already had a slug. Changing a published slug replaces the old route without adding a redirect. Returning to draft removes only that article's routes.

If a published article with a custom URL returns a 404, first check its publication dates and slug. Retry `news-edit` by ID with only `status` set to `published`. This restores a missing route without changing the modification date. If another article or module owns the destination, the command refuses the change before saving. Choose a different URL and try again.
