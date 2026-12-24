# MCP Connect

Connect Claude and other AI agents to your whole [Pelican](https://pelican.dev) account through the
[Model Context Protocol](https://modelcontextprotocol.io).

You add one address to your agent, sign in to the panel in the browser and choose what the agent may do. It
then works with all your servers, with your rights and never more than that.

| Sign in | Your profile |
|---|---|
| ![Page to allow an agent](https://raw.githubusercontent.com/lennoxdotzip/pelican-mcp-connect/main/docs/screenshots/authorize.png) | ![MCP tab in the profile](https://raw.githubusercontent.com/lennoxdotzip/pelican-mcp-connect/main/docs/screenshots/profile.png) |

| Choose for each area | See what an agent did |
|---|---|
| ![Access for each area](https://raw.githubusercontent.com/lennoxdotzip/pelican-mcp-connect/main/docs/screenshots/custom.png) | ![Activity log with a robot next to what an agent did](https://raw.githubusercontent.com/lennoxdotzip/pelican-mcp-connect/main/docs/screenshots/activity.png) |

## Features

- **One connection for all servers**, not one per server.
- **Sign-in through the browser** with your panel account, including two-factor authentication. No key to
  copy. For agents without a browser there are personal tokens.
- **An MCP tab in the profile** shows every connected agent. Limit each one to certain areas and servers,
  change that later, or disconnect it.
- **Roles decide who has MCP.** Without the permission there is no tab, no sign-in and no access. You can also
  open it to every user in the settings.
- **55 tools** for power, console, files, backups, databases, schedules, ports, settings, users and the admin
  area. An agent only sees the ones it may use.
- **The activity log** names the agent behind each action, and can show only what agents did. Your profile lists what your agents did on all your servers.
- **Resource packs:** works with
  [Minecraft Resourcepack Provider](https://github.com/FreshDoktor/Pelican-RessourcePack-Provider) if it is
  installed. Other plugins can [add their own tools](docs/extending.md).
- English and German.

## Requirements

- Pelican Panel 1.0
- `APP_URL` in the panel's `.env` is the address you open the panel with, including `https://`
- If the panel is behind a reverse proxy, `TRUSTED_PROXIES` in the `.env` contains its address. Otherwise all
  users seem to have the same IP address and share the limit for registering new agents.
- For claude.ai and other agents in the cloud, the panel has to be reachable from the internet

## Installation

1. Get `mcp-connect-<version>.zip` from the releases, or build it with `bun install && bun run release`.
2. In the admin area, open **Plugins**, choose **Import from File** and upload the zip.
3. Open the actions menu of **MCP Connect** and click **Install**. The queue worker has to be running.
4. Under **Roles**, give the roles that should have MCP the permission **Use** under **Mcp**. Root admins have
   it already. To allow everyone instead, open the plugin's settings.

If another plugin already uses the address `/mcp` of your panel, disable it first.

> Pelican opens the admin area for every user who has any role permission. Someone with only the **Mcp**
> permissions can therefore open an almost empty admin area. If you don't want that, allow MCP for everyone in
> the plugin's settings instead of using a role.

## Connecting an agent

The exact address and command are in your profile, in the **MCP** tab.

**Claude Code**

```bash
claude mcp add --transport http --scope user pelican https://panel.example.com/mcp
```

Then type `/mcp` in Claude Code and choose **Authenticate**, or run `claude mcp login pelican`.

**claude.ai and Claude Desktop:** add `https://panel.example.com/mcp` as a custom connector.

**Agents without a browser:** create a token in the MCP tab and send it with each request:

```bash
claude mcp add --transport http pelican https://panel.example.com/mcp --header "Authorization: Bearer <token>"
```

## Permissions

An action needs all of these to be allowed:

1. **The role** of the user has the MCP permission, unless the settings allow MCP for everyone.
2. **The connection** was granted the area and the server.
3. **The user** may do it on this server, just like in the panel itself.

| Role permission | Allows |
|---|---|
| Use | Connecting agents |
| Create Tokens | Creating personal tokens |
| Admin Tools | Granting an agent the admin area, as far as the other role permissions go |
| Manage Connections | Seeing and ending the connections of all users |

All of it is checked again on every request, so changes apply at once.

## Documentation

- [Reference](docs/reference.md): all tools, settings and security details
- [Extending](docs/extending.md): offer tools from your own plugin
- [Development](docs/development.md): tests, checks and releases

## License

MIT, see [LICENSE](LICENSE).
