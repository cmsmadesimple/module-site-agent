## Connect your assistant

1. Go to **Site Admin → Site Agent → Connection**. Copy the full server URL, usually `https://example.org/siteagent/mcp`.
2. In an assistant that supports MCP and OAuth, add a custom MCP server. Give it a recognizable name such as **Museum staging**. Paste the URL and choose **OAuth**.
3. Follow the sign-in link. Check the site address and the CMSMS account. Choose a short access period for testing and approve the connection.
4. Return to the assistant. Select the connection and ask the following.

> Use Museum staging to list the pages I can access. Show the IDs and titles of the first five. Don't edit anything.

Check one title and ID against the CMSMS page list. If the tool is missing, see [[Troubleshooting]].

### Local development sites

The MCP client must be able to reach the server and trust its HTTPS certificate. A hosted assistant usually cannot reach a computer's private `.local` address. For a local-only test, use a client running on a machine that can reach the site. Manually filling in OAuth details won't make an unreachable server accessible.

### Ending access

Use **Disconnect** on the Connection tab when you finish. Signing out of CMSMS leaves the assistant's grant active until expiry or revocation. A new authorization for the same CMSMS account replaces the earlier grant. If a scheduled review stops working after reconnecting elsewhere, check which connection is current.
