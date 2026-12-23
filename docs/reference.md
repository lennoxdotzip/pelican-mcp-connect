# Reference

## Settings

Admins find them under **Plugins → MCP Connect → Settings**. They are saved in the panel's `.env`.

| Variable | Default | Meaning |
|---|---|---|
| `MCP_CONNECT_ACCESS` | `roles` | `roles`: only users with the role permission. `everyone`: every user, for the servers they have access to. The admin tools need a role either way. |
| `MCP_CONNECT_READ_ONLY` | `false` | Turns every tool that changes something off, for all connections. |
| `MCP_CONNECT_IDLE_DAYS` | `90` | A browser sign-in ends after this many days without use. |
| `MCP_CONNECT_ACCESS_TOKEN_MINUTES` | `60` | Lifetime of an access token. Agents renew it on their own. |
| `MCP_CONNECT_RATE_LIMIT` | `180` | Requests per minute and connection. |

## Areas and tools

Every area has two levels: *Read* and *Manage*. *Manage* includes *Read*.

| Area | Read | Manage |
|---|---|---|
| Servers | `list_servers`, `get_server`, `get_server_activity` | `power_server` |
| Console | `read_console` | `send_command` |
| Files | `list_files`, `read_file`, `search_files`, `get_download_url` | `edit_file`, `write_file`, `create_directory`, `move_file`, `copy_file`, `delete_files`, `compress_files`, `extract_archive`, `set_file_mode`, `download_from_url`, `get_upload_url` |
| Backups | `list_backups`, `get_backup_download_url` | `create_backup`, `restore_backup`, `delete_backup`, `toggle_backup_lock` |
| Databases | `list_databases` | `create_database`, `rotate_database_password`, `delete_database` |
| Schedules | `list_schedules` | `create_schedule`, `update_schedule`, `run_schedule`, `delete_schedule`, `add_schedule_task`, `update_schedule_task`, `delete_schedule_task` |
| Ports | `list_allocations` | `add_allocation`, `set_allocation_note`, `set_primary_allocation`, `remove_allocation` |
| Startup & settings | `get_startup` | `set_startup_variable`, `set_docker_image`, `rename_server`, `reinstall_server` |
| Users of a server | `list_subusers` | `invite_subuser`, `update_subuser`, `remove_subuser` |
| Admin area | `admin_read` | `admin_write` |

The admin tools leave out what would give an agent more rights than it was granted, or show it a secret:

- the configuration of nodes (it contains their token) and the passwords of databases
- plugins, webhooks and roles
- the password of a user, and changing the email of an existing one
- changing the address of an existing node or database host, because the panel would send its secret there

`get_server_activity` shows every entry, but the details of an entry only if the connection has the area it
belongs to. The commands typed in the console need *Console*, for example.

What an agent changes through the admin area is in the panel's activity log, with the user and the agent. The
panel does not log the ports (allocations) of nodes, whoever changes them.

## Resource packs

If the plugin
[Minecraft Resourcepack Provider](https://github.com/FreshDoktor/Pelican-RessourcePack-Provider) is installed
and enabled, five more tools appear in the area *Files*:

| Tool | Does | Permission on the server |
|---|---|---|
| `get_resource_pack` | Shows the hosted pack and whether `server.properties` uses it | `file.read` |
| `upload_resource_pack` | Hosts a zip from the server's files and enters it in `server.properties` | `file.create`, `file.read-content`, `file.update` |
| `apply_resource_pack` | Enters the hosted pack, sets whether it is required and the prompt | `file.update` |
| `unapply_resource_pack` | Removes the pack from `server.properties` | `file.update` |
| `delete_resource_pack` | Deletes the hosted pack | `file.delete` |

A pack always comes from the files of the server. An agent sends a local zip there with `get_upload_url`,
fetches one with `download_from_url`, or packs a directory with `compress_files`. This keeps large files out
of the conversation. As on the plugin's own page, only Minecraft servers are supported.

## Security

- **Protocol:** OAuth 2.1 with PKCE (S256 only), for public clients. Applications identify themselves with a
  metadata document (their id is a URL) or register themselves. Both only gives them a name; access needs a
  user who allows it.
- **Allowing an agent** always takes a click by a signed-in user. The page shows where the browser is sent
  afterwards and can't be embedded in other websites. If the panel requires two-factor authentication, it has to
  be set up first.
- **Tokens** are stored as hashes. Refresh tokens change with every use, and if an old one shows up again
  later, the whole connection ends.
- **A new password** ends all browser sign-ins of agents. Personal tokens stay valid, like API keys. Delete them
  in the MCP tab.
- **Metadata documents** are only loaded from public addresses, without following redirects.
- **Limits** apply to new registrations per IP address, and to requests and renewals per connection. No one can use
  them up for others who are already signed in.
- **Panel permissions** are enforced by the panel: most tools call its client API as the user. The few things
  that API does not offer check the same permissions themselves.

### Why not SSH keys or signed-in devices?

MCP applications can't sign a request with an SSH key, so the keys in the profile are of no use to them. The
browser sign-in does use your existing session: if you are signed in to the panel, you only click **Allow
access**.

## Clean-up

`php artisan mcp-connect:prune` removes expired connections and applications nobody uses, including those
that registered more than a week ago without anyone signing in. It runs daily through the panel's scheduler.
