## Choose the files you need

> [!WARNING]
> **SiteAgent is experimental. Use it with caution.**
>
> The optional News, LISE and MAMS packages distributed with SiteAgent contain **experimental third-party patches**. These patches do **not** come from the modules’ official developers. **Use at your own risk!**

Start with CMS Made Simple 2.2.20 or newer. Back up your database and module directories before upgrading an existing site. Try the upgrade on a copy first.

Open [SiteAgent releases](https://github.com/cmsmadesimple/module-site-agent/releases) and expand **Assets** for the version you want. Choose the SiteAgent XML matching that release. The optional companion XML files are on the [v0.6.0 release](https://github.com/cmsmadesimple/module-site-agent/releases/tag/v0.6.0). You can download them separately without installing an older SiteAgent.

| File | When to use it |
| --- | --- |
| `SiteAgent-<version>.xml` | Install SiteAgent through Module Manager. This is enough for the core page tools. |
| `News-2.51.15-siteagent.1.xml` | Optional build of the core News module with authenticated commands and the article URL fix. Check [[News]] before upgrading. |
| `LISE-1.5.8-siteagent.1.xml` | LISE by **@jomorg**. Optional SiteAgent patch for instance commands and batch imports. |
| `MAMS-1.2.3-siteagent.1.xml` | MAMS by **@jomorg**. Optional SiteAgent patch for protected pages and membership commands. Requires CMSMSExt 1.5.4 and SmartyExt 1.0 or newer. |

The SiteAgent ZIP and tar.gz are alternative distributions. GitHub's two **Source code** downloads are repository snapshots. Choose the module XML for Module Manager.

**Already using News, LISE or MAMS?** Each companion is a full module that replaces files in the existing module directory. Compare any customizations first. These are SiteAgent builds, separate from the upstream module releases. Module Manager displays `1.5.8-beta.2-siteagent.1` for LISE and `1.2.3-beta.2-siteagent.1` for MAMS. Those internal versions let CMSMS upgrade the existing LISE and MAMS `beta.1` builds. The News XML uses `2.51.15-siteagent.1` internally and can upgrade 2.51.14. If your installed version is equal or newer, stop and check compatibility before continuing.

## Set up a first account

1. Open **Module Manager** in the CMSMS admin area. Upload the SiteAgent XML and complete installation or upgrade. Install any needed companion separately and check its status.
2. In CMSMS **Group Permissions**, give an active group **Use SiteAgent**. Make sure your test account belongs to it and can access at least one page.
3. Open **Site Admin → Site Agent**. Ask an administrator to check that `pages_list` is available. If you have **My commands**, choose **Select none**, tick `pages_list` and click **Save my commands**. This affects only your account.
4. Follow [[Connection]], then check the returned page list against CMSMS.

**Using 0.6.2?** The **MCP commands** tab controls every account. Avoid clearing the shared list for a personal test. Use a development copy for a restricted first run.

**Upgrading to the four-tab layout?** The saved site selection becomes the **Site-wide limit**. Groups and users inherit it until you customize their lists. Only CMSMS Administrators can edit **Group permissions** and **Media settings**. Review any users who previously managed these settings through **Manage SiteAgent Commands** alone. See [[Security]].
