## I can't discover OAuth settings

Copy the exact HTTPS URL from **Connection**. Check from the machine or service running the MCP client. A private hostname, untrusted certificate or redirect to a sign-in page can block discovery. See [[Connection]].

## A tool is missing

1. Confirm the module is installed, active and upgraded in Module Manager.
2. Check **Site Admin → Site Agent → MCP commands**. Save the command selection, including the correct LISE instance if applicable.
3. Refresh the assistant's tool list or reconnect. Check the connected CMSMS account and its permissions. A client refresh cannot install a missing module command.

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
