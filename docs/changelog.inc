<h4>Version 0.8.0</h4>
<ul>
    <li>Detect MariaDB and MySQL dump clients in standard installation directories, including <code>/usr/local/bin</code>. Administrators can select and test the client in Database settings (<a href="https://github.com/cmsmadesimple/module-site-agent/issues/5">#5</a>).</li>
    <li>Updated the Site Agent menu, module icon and connection approval screen with a bracketed sparkle.</li>
    <li>Removed <code>module_commands</code>. Use the standard MCP tool list for enabled commands and <code>module-list</code> for installed versions.</li>
    <li>Review authenticated tool calls in <strong>Audit log</strong> (<a href="https://github.com/cmsmadesimple/module-site-agent/issues/2">#2</a>). Filter by account, date, module, command, agent connection or outcome. Open an entry to copy a summary or a permission-checked link.</li>
    <li>Administrators and accounts with <strong>View All SiteAgent Activity</strong> see all users by default. Other users see only their own activity. Open <strong>View Filter</strong> for account and command dropdowns, UTC date shortcuts and outcome filters.</li>
    <li>Choose Basic, Standard (default) or Detailed auditing. Detailed records selected before-and-after values for successful writes and file metadata for completed uploads, up to 2 KB of additional data per entry. Module commands can opt in with <code>getSiteAgentAuditDetails()</code>.</li>
    <li>Administrators can choose which outcomes to record, how much detail to keep, how many entries to show and when to remove old entries. The default retention period is 30 days.</li>
</ul>
<h4>Version 0.7.0</h4>
<ul>
    <li>Media settings now let you enter the upload limit in KB or MB. Existing limits are preserved.</li>
    <li>Choose tools for your own account in <strong>My commands</strong> without changing anyone else’s selection (<a href="https://github.com/cmsmadesimple/module-site-agent/issues/1">#1</a>). Save an empty list to disable all tools for yourself, or choose <strong>Follow group permissions</strong> to inherit again.</li>
    <li>Existing site settings stay in place. Administrators can restrict each active group in <strong>Group permissions</strong>. The group and media tabs now require CMSMS Administrators membership. Personal choices can only narrow access. The same rules apply to tool lists, module command inventories and direct calls, including separate LISE instances.</li>
    <li>Editors with Add Pages can use <code>pages_create</code> when the alias field is restricted (<a href="https://github.com/cmsmadesimple/module-site-agent/issues/6">#6</a>). SiteAgent lets CMSMS generate the alias when enabled and still checks the parent page. Page argument errors now identify missing and unknown fields.</li>
</ul>
<h4>Version 0.6.2</h4>
<ul>
    <li>SiteAgent now follows both <code>template:</code> and <code>cms_template:</code> when a Smarty page template extends a parent.</li>
    <li><code>pages_edit</code> can save <code>body_html</code> when the parent defines the main content area. This fixes the <code>Unknown content block content_en</code> error (<a href="https://github.com/cmsmadesimple/module-site-agent/issues/3">#3</a>).</li>
    <li><code>pages_read</code> and <code>pages_edit</code> now recognize inherited fields such as <code>meta_description</code> and <code>meta_keywords</code>. You can edit them individually without changing the page’s general metadata.</li>
</ul>
<p><strong>After upgrading</strong>, run <code>pages_read</code> again before editing an affected page. The newly visible fields change its revision token. No template changes are needed.</p>
<h4>Version 0.6.1</h4>
<ul>
    <li>Compatible MCP clients can now register their own OAuth callback URLs. This fixes the registration error in Claude on the web and lets new clients connect without waiting for a SiteAgent update.</li>
    <li>SiteAgent checks that the callback matches the client's registration and shows the destination on the CMSMS approval screen.</li>
    <li>Existing ChatGPT and local clients can continue to connect. Each user still signs in through CMSMS and can run only the tools their account is allowed to use and the site has enabled.</li>
</ul>
<p>If a Claude connection failed on 0.6.0, retry it after upgrading. If you need to add the connector again, use the URL from <strong>Site Admin &rarr; Site Agent &rarr; Connection</strong> and choose <strong>OAuth &rarr; Automatic registration (DCR)</strong> in Claude. Start by asking Claude to list a few pages.</p>
<h4>Version 0.6.0</h4>
<p><strong>SiteAgent is experimental. Use it with caution.</strong> Test on a copy of your site first. Back up your files and database before enabling commands that can change or delete content.</p>
<p>The optional News, LISE and MAMS packages contain experimental third-party patches. The official module developers did not provide these patches. <strong>Use at your own risk!</strong></p>
<ul>
    <li>Filter discovery by user permissions for participating modules and check again on execution. Return structured MCP errors alongside readable messages.</li>
    <li>Keep local file arguments out of supported MCP workflows. The MAMS companion adds inline property previews and confirmed updates. LISE checks instance permissions and item ownership.</li>
    <li>Filter module_commands by module to inspect enabled MCP arguments and the module version. Built-in import descriptions now explain inline content.</li>
    <li>Check user-defined tag syntax with preview before saving. Invalid PHP is rejected and successful saves return a verified checksum.</li>
    <li>Read and edit supported MAMS protected page fields while preserving membership restrictions.</li>
    <li>Choose allowed media folders, file types and size limits. Manage public images, documents and import files through separately enabled tools.</li>
    <li>Read database templates by name or ID and check revisions before updating shared content.</li>
    <li><strong>@jomorg</strong> is the author of LISE and MAMS. The SiteAgent patches are separate contributions.</li>
    <li>Use the optional patched News, LISE and MAMS XML packages from the SiteAgent release for the corresponding module features. The News companion keeps article URLs working when you publish drafts, change slugs or unpublish articles. LISE supports instance-specific template editing, batch previews, imports, exports and rollback.</li>
</ul>
<h4>Version 0.5.1</h4>
<ul>
    <li>pages_edit now finds content blocks defined in a parent template, so pages that use Smarty inheritance ({extends file="cms_template:Master"}) can change template and design. A property-only edit no longer needs the default content block.</li>
    <li>body_html and content_blocks_html accept tags of installed plugin modules, such as {FormBuilder form='contact'}, when every parameter is a plain literal. Variables, modifiers and nested tags are still rejected.</li>
    <li>pages_edit and pages_delete refuse a page another user has open in the admin editor, and a successful pages_edit releases the lock held by the connected user, like Save in the editor.</li>
</ul>
<h4>Version 0.5.0</h4>
<ul>
    <li>Experimental: the commands design-import, gcb-set, stylesheet-import, template-import, template-file-export, template-file-import, udt-import and event-send are marked (experimental) in the MCP commands list. The import commands now take their content directly in the tool call, up to 2 MiB. The site-approved operation file (lib/deployment-operations.php) is no longer used.</li>
    <li>The MCP request body limit is raised from 64 KiB to 4 MiB.</li>
</ul>
<h4>Version 0.4.1</h4>
<ul>
    <li>SiteAgent now passes the authenticated CMSMS user ID to module commands that support setAuthenticatedUserId().</li>
    <li>Compatible modules such as News can enforce the connected user's permissions and record the correct author when creating articles.</li>
</ul>
<h4>Version 0.4.0</h4>
<ul>
    <li>Trusted editors can create and edit HTML in the default and named page content blocks while preserving existing static CMS module embeds and template includes.</li>
    <li>Added an optional image upload tool for JPEG and PNG files. It requires the Use FileManager Advanced permission and explicit selection in SiteAgent.</li>
</ul>
<h4>Version 0.3.4</h4>
<ul>
    <li>Select commands separately for each LISE instance. Each instance-specific command targets its own instance, and discovery no longer logs inherited LISE commands as duplicates.</li>
</ul>
<h4>Version 0.3.3</h4>
<ul>
    <li>First release from the official CMS Made Simple SiteAgent repository. The release includes the installable module XML, ZIP and tar.gz packages.</li>
</ul>
<h4>Version 0.3.2</h4>
<ul>
    <li>OAuth: the ChatGPT connector redirect address can now register and sign in, and the authorization response includes the issuer (iss) parameter, which the metadata now advertises.</li>
</ul>
<h4>Version 0.3.1</h4>
<ul>
    <li>Fixed pages_delete. It was routed to the page rename path, reported success and left the page in place.</li>
    <li>gcb-get and template-export now work for users with the Modify Templates permission, not only for the template owner.</li>
</ul>
<h4>Version 0.3.0</h4>
<ul>
    <li>Commands from other installed, active modules are discovered automatically and listed under the module name. They stay off until an administrator ticks them, and the selection is checked on every call.</li>
    <li>Command discovery and the cmscli built-in commands run through a bundled PHP port of the cmscli runtime, so the cmscli module is no longer needed.</li>
    <li>Added the pages_delete tool. It needs the Remove Pages permission, refuses the default page and pages with children, and is off until selected.</li>
    <li>Removed the cmscli content-* commands. The pages_* tools are the single set of page tools.</li>
    <li>The commands tab has Select all, Select none, Select read-only and Default buttons, a two-column layout and a warning icon on destructive commands.</li>
    <li>New installs switch on a default set of read-only commands.</li>
    <li>Added OAuth sign-in for clients that use a localhost callback address.</li>
    <li>Rewrote the help with setup steps for Codex and command-line clients.</li>
    <li>Moved lib classes to the CMSMS class file naming so they load automatically, and log through audit().</li>
</ul>
<h4>Version 0.2.0</h4>
<ul>
    <li>Added group permissions for OAuth access and command selection.</li>
    <li>Capped the connection duration.</li>
    <li>Audit entries now record the acting user.</li>
    <li>Moved admin text to language files.</li>
</ul>
