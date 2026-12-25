# Command arguments and permissions

Start with [[your first command|Developers]]. This page describes how SiteAgent exposes a module command and what the module must enforce.

## How discovery works

SiteAgent asks active modules with the `clicommands` capability for `get_cli_commands($app)`. Return command objects derived from `CMSMS\CLI\GetOptExt\Command`. SiteAgent can construct these objects during discovery, including when someone opens a list of tools. Keep constructors free of writes and expensive queries. Do the work in `handle()`.

Choose a unique, module-prefixed name such as `workshop-session-list`. Names must start with a lowercase letter, contain only lowercase letters, digits and hyphens, and fit in 64 characters. Reserved names and invalid commands are skipped. When two modules claim the same name, only the first provider is exposed. Check the CMSMS admin log for duplicate names.

The command selection controls which tools reach a connected account. In the four-tab layout, SiteAgent checks the site limit, eligible group memberships and any saved personal list for discovery and direct calls. See [[Security]]. A successful check alone cannot authorize a specific record or a change of publication status. Enforce those rules in your module using the authenticated account ID.

## How arguments appear in MCP

SiteAgent builds the input schema from the command's options and operands. An operand is a positional CLI argument, such as a session ID. An option is a named argument or flag.

| Declaration | MCP value | Example |
| --- | --- | --- |
| Flag without an argument | Boolean | `"include-version": true` |
| Single option with a value | String | `"limit": "10"` |
| Repeatable option | Array of strings | `"tag": ["php", "cms"]` |
| Single operand | String | `"session": "42"` |
| Multiple operand | Array of strings | `"session": ["42", "43"]` |

For a session lookup, add the following declarations after the parent constructor call in a separate command.

```php
$this->addOperand(new \GetOpt\Operand('session', \GetOpt\Operand::REQUIRED));
$this->addOption(
    \CMSMS\CLI\GetOptExt\Option::Create(null, 'limit', \GetOpt\GetOpt::REQUIRED_ARGUMENT)
        ->setDescription('Maximum number of results, from 1 to 50')
);
```

A required operand must be present. An option with `REQUIRED_ARGUMENT` needs a value when supplied. Check mandatory options, ranges, formats and object ownership in the handler. For example, validate that a supplied limit is an integer between 1 and 50 before using it.

Argument names use letters, digits, underscores and hyphens, start with a letter or digit and have a 64-character limit. Use distinct names for operands and options. When a name overlaps, SiteAgent prefixes the operand with `operand-`. Each string is limited to 65,536 bytes and each list to 100 strings. Unknown arguments are rejected.

### Keep local options private

For a command with a local `--file` option, add this method to the command class.

```php
public function getCliOnlyOptions(): array
{
    return ['file'];
}
```

SiteAgent omits the option from the remote schema and rejects it if supplied. Also reject the option in your authenticated handler. Never accept arbitrary server paths through another argument. Use a validated inline value or a separately authorized media operation instead.

## Who can run the command?

| Check | Responsible component |
| --- | --- |
| Valid connection and **Use SiteAgent** | SiteAgent |
| Administrator enabled the individual command | SiteAgent |
| Module permission, record visibility and allowed state changes | Your module |

SiteAgent passes the server-verified user ID through `public function setAuthenticatedUserId(int $uid): void` immediately before `handle()`. Older commands without the setter still run. Implement it for any command that needs the connected identity. Without a permission hook, a tool can appear even when the module will deny the current user.

On the module class, optionally implement `public function canRunSiteAgentCommand(int $uid, $command, ?array $arguments = null): bool`. Return true only if this account can use the command. During discovery `$arguments` is null. At execution SiteAgent checks again with the supplied arguments and any bound instance. Check object ownership and state in the handler too. Keep this hook read-only. A failed check hides the tool. A provider without the hook keeps the original discovery behavior.

SiteAgent omits options named `file`, `filename` or `path`. For other local options, use `getCliOnlyOptions()`. For trailing optional positional arguments, return their names from `public function getCliOnlyOperands(): array`. A required filesystem operand cannot be skipped. Provide an inline alternative and reject paths inside the remote handler.

On a tool failure, check `isError` and `structuredContent.error` for `code`, `message` and `details`. For `REVISION_CONFLICT`, read the latest value and review the change again. A module's safe `DomainException` maps to `REQUEST_REJECTED`. Unexpected failures return `COMMAND_FAILED`. The text response remains available to older clients.

For the read-only example in [[Developers]], add this to your module class if all its commands require the same permission.

```php
public function canRunSiteAgentCommand(int $uid, $command, ?array $arguments = null): bool
{
    return $uid > 0 && check_permission($uid, 'View Workshop');
}
```

For example, a Workshop writer might edit a draft but lack permission to publish. Check both the saved status and the requested status. Otherwise a writer could change an already published record by omitting the status argument. Record the authenticated creator on new records and preserve the original author on edits.

## Adding writes safely

1. Read the current record and check access to that specific object. Validate every proposed field before saving.
2. For changes that could lose data, implement a preview. Bind any approval receipt to the authenticated user, target, exact proposed change and expiry. A command name or a warning icon does not enforce confirmation.
3. Recheck permissions and the record revision at apply time. Reject stale or reused receipts. Use the module's own APIs for relationships, routes and other side effects.
4. Return the affected ID and outcome. Let callers read back the result. Make retries safe and document which effects can be undone.

Use `throw new \DomainException('The session has changed. Read it again.');` for an error safe to display. SiteAgent returns that message with `isError` set to true. A `RuntimeException` from the handler produces a generic command failure. Keep credentials, SQL and private data out of both output and error messages.

Continue to [[Testing your commands|Testing-commands]].
