# Add a SiteAgent command to your module

**SiteAgent is experimental. Use it with caution.** Work on a development site with a test account.

This tutorial adds a read-only `workshop-info` command to an existing CMS Made Simple module named `Workshop`. By the end, an authorized user can ask an assistant which version of Workshop is installed. Substitute your own module name, namespace and permission throughout.

SiteAgent discovers standard CMSMS CLI commands from active modules. It provides the command runtime, so your users can connect without installing CMSCLI separately. You do not need to modify SiteAgent or add a new MCP endpoint.

## 1. Register the command

Add these methods to the module class in `modules/Workshop/Workshop.module.php`. If your module already implements either method, merge the capability and command into the existing logic. Keep the other capabilities and commands.

```php
public function HasCapability($capability, $params = array())
{
    return $capability === 'clicommands';
}

public function get_cli_commands($app)
{
    return [new \Workshop\Commands\InfoCommand($app)];
}
```

The example uses a module permission called **View Workshop**. Reuse an appropriate existing permission or create it with `$this->CreatePermission('View Workshop');` in your install and applicable upgrade logic. Grant it to your test group in CMSMS. Use the same permission name in the handler.

## 2. Implement the command

Create `modules/Workshop/lib/Commands/class.InfoCommand.php`. Keep the namespace and filename aligned so the CMSMS module autoloader can find it.

```php
<?php
namespace Workshop\Commands;

use CMSMS\CLI\App;
use CMSMS\CLI\GetOptExt\Command;
use CMSMS\CLI\GetOptExt\Option;

class InfoCommand extends Command
{
    private $uid;

    public function __construct(App $app)
    {
        parent::__construct($app, 'workshop-info');
        $this->addOption(
            Option::Create(null, 'include-version')
                ->setDescription('Include the installed Workshop version')
        );
    }

    public function getShortDescription()
    {
        return 'Show the Workshop module name and optionally its version';
    }

    public function setAuthenticatedUserId(int $uid): void
    {
        $this->uid = $uid;
    }

    public function handle()
    {
        $uid = $this->uid;
        $this->uid = null;
        if (!$uid || $uid < 1 || !\check_permission($uid, 'View Workshop')) {
            throw new \DomainException('View Workshop permission is required.');
        }

        $module = \cms_utils::get_module('Workshop');
        $result = ['module' => $module->GetName()];
        if ($this->getOption('include-version')->getValue()) {
            $result['version'] = $module->GetVersion();
        }
        echo json_encode($result, JSON_THROW_ON_ERROR);
    }
}
```

SiteAgent builds the tool description from the command object. It parses the arguments, passes the authenticated CMSMS account ID to the optional setter, then calls `handle()`. The example consumes the ID once and checks authorization before reading module data.

This example deliberately requires an authenticated identity. A direct CMSCLI call without one will be denied. If you already support local CLI use, keep its authorization policy separate. Never infer the MCP user's identity from a browser session, a tool argument or a default administrator ID.

## 3. Enable and try it

1. Install or upgrade Workshop on the test site and make sure it is active.
2. Give the test account **Use SiteAgent** and **View Workshop**. Have an administrator enable `workshop-info` under Workshop in the site and group lists. If the account uses a personal list, select it in **My commands** too. See [[Security]] for the steps for your version.
3. Follow [[Connection]] and refresh the client's tool list. Ask the assistant the following.

> Use workshop-info to show the installed Workshop version. Make no changes.

With the version flag enabled, a module at version 1.0.0 prints `{"module":"Workshop","version":"1.0.0"}`. SiteAgent captures that output as a string in `value`. See [[Testing your commands|Testing-commands]] for the MCP request and checks with a second account.

## Optional audit details for writes

SiteAgent records command history independently. To contribute changes, expose a public method on the command object. No SiteAgent dependency is required. Clear the stored details at the start of each call. Populate them only after a confirmed write, using values from your module. Return null for reads, previews, failed writes and unchanged records.

```php
private ?array $auditDetails = null;

public function getSiteAgentAuditDetails(): ?array
{
    return $this->auditDetails;
}

```

Inside `handle()`, after the module successfully saved a status change, assign the result.

```php
$this->auditDetails = [
    'operation' => 'edit',
    'id' => (int) $articleId,
    'changes' => ['status' => [$previousStatus, $savedStatus]],
];
```

SiteAgent calls this method only for eligible successful commands when Detailed is enabled. Keep the method side-effect free. It receives no arguments. Never return credentials, content, form data or personal information. The CMSMS user and command are supplied by SiteAgent.

- Return a positive integer `id` and `operation` of `create`, `delete` or `edit`. Creation and deletion use the ID alone.
- For an edit, each change is a two-element list in previous, saved order. Boolean fields are `active`, `show_in_menu`, `cachable`, `secure`, `searchable`, `disable_wysiwyg` and `wants_children`.
- Integer fields are `parent_id`, `template_id`, `design_id` and `category_id`. Allowed `status` values are `draft`, `published`, `pending`, `archived`, `active` and `inactive`.
- Unknown fields, invalid pairs, unchanged values and arbitrary text are ignored. Extra detail is limited to 2,048 bytes after JSON encoding. The ordinary audit event survives a missing or failed callback.

## Where to go next

- [[Arguments and permissions|Command-arguments]] explains the generated tool schema, local-only options and safe writes.
- [[Testing your commands|Testing-commands]] covers denied requests, troubleshooting and a release checklist.
- The [News command base class](https://github.com/cmsmadesimple/module-news/blob/main/lib/Commands/class.NewsCommand.php) shows how several commands can share identity handling. Use your module's own permissions and local CLI policy.
