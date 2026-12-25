## Edit a members-only page

MAMS was written by **@jomorg**.

> [!WARNING]
> The optional MAMS package distributed with SiteAgent contains **experimental third-party patches**. These patches do **not** come from the official MAMS developer. **Use at your own risk!**

[Download MAMS-1.2.3-siteagent.1.xml](https://raw.githubusercontent.com/wiki/cmsmadesimple/module-site-agent/downloads/MAMS-1.2.3-siteagent.1.xml) · [[Installation and upgrade notes|Installation]]

A MAMS protected page appears in the CMSMS page tree. Its access rules decide which visitors can open it. The CMSMS groups in [[SiteAgent's Group permissions tab|Security]] control what the assistant can do. Changing that selection does not change which MAMS members can view a protected page.

Use the compatible MAMS build in [[Installation]]. Enable `pages_list`, `pages_read` and, when ready, `pages_edit`. You can leave membership commands disabled for this task.

> Find “Member resources”. Check that it is a protected page. Show me the welcome paragraph and propose a shorter version. Keep all access rules, links and other blocks unchanged. Wait for approval.

1. Verify the page ID and type `mams_protected_page`. Read the source and revision.
2. Submit only the changed field with that revision. Supported fields include the title, menu text, main and named content blocks, template ID and design ID. See [[Core]] for HTML editing.
3. Read back the page and check it as both a member and a signed-out visitor. A template assignment can change the layout. It does not edit the template source or grant membership.

Manage groups and protection rules in MAMS. The legacy `pages_update` tool and standard page deletion are unsuitable for protected pages.

## Inspect membership settings

`mams-group-list` lists groups. `mams-props-list` lists property definitions. `mams-group-list-props` shows the properties associated with a group.

> List group names and the property definitions for the Members group. Omit member accounts and values.

The companion checks group, user and property permissions separately. For `mams-prop-edit`, the account needs **Modify MAMSUserProps** or, when using separate MAMS permissions, **MAMS Modify MAMSUserProps**. If the permission is missing, the command stays unavailable to ordinary accounts. The active authentication provider must also support property edits.

Send `prop` and `definition-json` containing the proposed prompt or text field lengths. Review the preview. To apply, repeat the same request with the returned revision in `expected` and set `confirm` to true. Read the definition again to verify it. Filenames, renaming and type changes are unavailable over MCP.

Treat membership tools as sensitive. Older commands may lack granular permission checks. Leave `mams-user-list` and all account changes disabled unless every connected user is trusted for that access. Files in [[Media]] can be public even when linked from a protected page.
