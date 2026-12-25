# Audit log

In **Site Admin → Site Agent → Audit log**, you see calls made through your CMSMS account. Administrators and authorized reviewers see **All users** by default. To let a reviewer do that without making them an administrator, grant **Use SiteAgent** and **View All SiteAgent Activity** through active CMSMS groups.

## Investigate a change

1. Select **View Filter**. Reviewers can choose a **CMSMS user**, including accounts with no recorded calls. Choose a module to narrow the command list. Module, command and connection choices come from retained activity you can see. Choose an outcome or leave it at **Any**.
   - Enter dates in UTC or choose **Today**, **Last 7 days** or **Last 30 days**. Each range includes today. You can edit the dates before applying the filter.
   - Select **Apply filter**. **Applied** stays visible when the panel closes, even if nothing matches. Select **Clear filters** to reset all fields. Clicking an agent label in a result filters by connection.
2. Open the command. For example, an edit might show `pages_edit`, **Page #18**, `body_html` and **Successful**. Field names tell you what was submitted. With Detailed enabled, the change table can show body lengths and short revision IDs. The page body itself is excluded.
3. For a failed call, check the error code. For example, `REVISION_CONFLICT` means you should read the latest version and review the changes before trying again. A disabled or unavailable tool shows as **Denied**. An unrecognized command name is recorded as `unknown`.
4. Use **Back to audit log** to return to the same filters and page.

**Copy summary** includes the entry number, account name and ID, connection label, command, outcome and any available diagnostic details. The copied summary excludes the change table. **Copy link** omits your session key. The recipient must sign in and have access to the entry. A link stops working when access is revoked or the entry expires.

## What the log covers

SiteAgent records authenticated MCP tool calls from the time logging is enabled. It does not reconstruct old changes, record conversations, monitor manual CMS edits or identify the model behind a request. A successful call means the tool completed. A preview or a read can succeed without changing the site.

The connection label is based on the approved OAuth callback and a short identifier for the client registration. Older connections display **MCP** until you reconnect. Two assistants using the same registration can have the same label. The username is the CMSMS account at the time of the request.

## Configure logging

CMSMS Administrators can open **Log settings**. The defaults are 30 days, 25 rows per page and all three outcomes. Choose an **Audit detail level** for new entries.

| Level | What SiteAgent saves |
| --- | --- |
| Basic | CMSMS account, connection, module, command, outcome, error code and timing. |
| Standard (default) | Basic plus available target IDs and submitted field names. |
| Detailed | Standard plus selected changes for supported successful writes, capped at 2,048 bytes of additional JSON per entry. |

### What changed?

Open the entry and compare **Before** with **After**. For example, if an editor moves a page and updates its text, you might see parent ID 12 change to 18 and body length grow from 820 to 940 characters. The lengths describe the source including markup. Other blocks are counted together.

- **Pages** can show changed flags, parent, design and template IDs, short revision IDs and plain titles. Protected page title edits show lengths. Creation records the new ID. Deletion records the ID and, when suitable, the title.
- **Site name** changes can show the old and new names.
- **Uploads** can show the final filename, MIME type and stored size in bytes. Partial uploads have no change table. A rename can show the old and new filenames. A deletion can show the filename. Directory paths are excluded.
- **Module commands** can contribute selected, typed changes through the optional [[developer contract|Developers]]. Unsupported commands retain their ordinary audit entry.

Reads, previews, failures and denials have no extra change record. If the details exceed the byte limit or cannot be collected, the ordinary entry remains. Values are omitted or reduced to lengths for sensitive-looking or unsuitable labels. Titles and filenames can still contain personal information. Review who can see your audit log before enabling Detailed. Lowering the level will not remove older details.

The log excludes credentials, tokens, cookies, file contents, free-form error messages and raw requests and responses.

Clear all outcomes to stop recording. Saving a shorter retention period immediately deletes older entries. Expired entries are hidden immediately. Cleanup runs on the next tool call or admin visit when a day has passed since the previous cleanup. Uninstalling SiteAgent removes its log. The separate CMSMS admin log keeps its own history.
