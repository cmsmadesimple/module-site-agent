# Test a module command through SiteAgent

Use the read-only [[Workshop example|Developers]] on a development site. Keep real customer data and production credentials out of the test. The tests below use the same command with two CMSMS accounts.

## Prepare two accounts

- Give both accounts **Use SiteAgent**. Give only the first account **View Workshop**. Check inherited group permissions and avoid administrator accounts for this test.
- Have an administrator enable `workshop-info` for both accounts under [[the applicable command settings|Security]]. If either uses a personal list, include the tool there. Enable `module_commands` too if testing the inventory.
- Connect the first account using [[Connection]]. Use the client's authenticated MCP session so the example does not need a pasted access token.

## Check the generated schema

Call `tools/list` or inspect the client's tool list. Find `workshop-info` and check that `include-version` is a boolean. The command should have no required arguments and no identity field.

In an MCP client that lets you inspect JSON-RPC, send this request after initialization.

```json
{
  "jsonrpc": "2.0",
  "id": 1,
  "method": "tools/call",
  "params": {
    "name": "workshop-info",
    "arguments": {"include-version": true}
  }
}
```

For a successful call, parse `result.content[0].text` as JSON. Its `value` contains the command's captured output. The example prints JSON, so parse that string once more to read `module` and `version`. A command that prints plain text needs no second parse.

## Verify the boundaries

| Test | Expected outcome |
| --- | --- |
| First account, `{"include-version": true}` | The installed module name and version match Module Manager. |
| First account, `{}` or `{"include-version": false}` | Only the module name is returned. |
| First account, `{"include-version": "true"}` | Invalid arguments. A string is not a boolean. |
| First account, `{"uid": "1"}` | Unknown argument rejected. No identity can be selected by the caller. |
| Second account, valid arguments | Without the optional hook the module denies access. With the hook the tool is hidden and calling it directly returns `TOOL_UNAVAILABLE`. |
| Disable the command and retry using a previously listed tool | The tool disappears after refresh and a direct call is denied. |

If your client rejects malformed arguments before sending them, distinguish client validation from a server response. For a tool error returned by SiteAgent, check `result.isError` and the message in `result.content[0].text`. HTTP 200 alone does not establish success.

## Test the four-tab layout

Use a development site. For these checks, give both test accounts **View Workshop** and confirm the tool works for each one first.

1. Uncheck `workshop-info` in the first user's **My commands** and save. Check that the second account still has access.
2. On the first connection, confirm the tool is absent from `tools/list` and the Workshop inventory in `module_commands`. A direct call should return `TOOL_UNAVAILABLE`. Reconnect and verify that the choice persists.
3. Save an empty personal list and confirm that no tools remain. Choose **Follow group permissions** and verify access returns.
4. Disable the command in the first user's group and repeat the direct call. Check every group granting **Use SiteAgent**, since another membership can grant the same tool.
5. Turn the tool off at the site level. Verify both existing connections lose access. Restore the original lists after testing.

## Before releasing a write command

Test with disposable data and check stored values independently. Cover a denied write, a successful write, a repeated request, a stale revision and an attempt to edit another user's record. For batch changes, test an invalid row and verify whether any earlier rows were saved. Clean up the fixtures and restore the original command selection.

If you also support CMSCLI, test that path separately. Local CLI execution cannot demonstrate that the remote user ID, group permissions and site-wide selection work.

## If the tool is missing

Check the installed module version, active status, capability, namespace and command filename. Verify that the command name is unique and the constructor can run during discovery. Check the CMSMS admin log and the command selections for the account, then refresh the client. See [[Arguments and permissions|Command-arguments]] and [[Troubleshooting]].
