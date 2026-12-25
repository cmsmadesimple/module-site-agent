## Connect your assistant

1. Go to **Site Admin → Site Agent → Connection**. Copy the full server URL, usually `https://example.org/siteagent/mcp`.
2. In an assistant that supports MCP and OAuth, add a custom MCP server. Give it a recognizable name such as **Museum staging**. Paste the URL and choose **OAuth**.
3. Follow the sign-in link. Check the site address and the CMSMS account. Choose a short access period for testing and approve the connection.
4. Return to the assistant. Select the connection and ask the following.

> Use Museum staging to list the pages I can access. Show the IDs and titles of the first five. Don't edit anything.

Check one title and ID against the CMSMS page list. Your saved command choices follow your CMSMS account when you reconnect. If the tool is missing, check [[Security]] and [[Troubleshooting]] first.

### Use a client with dynamic registration

SiteAgent supports OAuth dynamic client registration (DCR) for public clients using authorization code and PKCE. The client discovers the endpoints from the MCP server URL. SiteAgent checks the registered callback at sign-in and shows its destination on the CMSMS approval page. Use a short access period for the first connection.

### Claude on the web

Use a SiteAgent build with dynamic registration support. In Claude, open **Connectors → Add → Add custom connector** and paste the URL from SiteAgent. Choose **OAuth** and **Automatic registration (DCR)** if prompted, then click **Connect** and approve access in CMSMS. In a Claude chat, open **+ → Connectors** and enable SiteAgent. For a Team or Enterprise workspace, an authorized workspace administrator adds the connector first. [Claude's connector setup guide](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp)

Test with the read-only page list above. The server needs a public HTTPS address that Claude can reach.

### Local development sites

The MCP client must be able to reach the server and trust its HTTPS certificate. A hosted assistant usually cannot reach a computer's private `.local` address. For a local-only test, use a client running on a machine that can reach the site. Manually filling in OAuth details won't make an unreachable server accessible.

### Ending access

Use **Disconnect** on the Connection tab when you finish. Signing out of CMSMS leaves the assistant's grant active until expiry or revocation. A new authorization for the same CMSMS account replaces the earlier grant. If a scheduled review stops working after reconnecting elsewhere, check which connection is current.
