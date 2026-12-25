# Changelog

All notable changes to this project will be documented in this file. Entries are grouped by
[Conventional Commits](https://www.conventionalcommits.org/en/v1.0.0/) type, and the project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.9]

### Features

* **profile:** the MCP tab shows what your agents did on all your servers, and can be filtered by agent

### Bug Fixes

* **settings:** a message instead of an error if the `.env` file is read-only, for which Pelican 1.0.1 added `PANEL_ENV_READ_ONLY`
* **oauth:** client metadata is not loaded from IPv6 addresses that stand for a private IPv4 one, however they are written

### Continuous Integration

* test against Pelican 1.0.1 too

### Miscellaneous Chores

* link to GitHub again instead of the Pelican Hub, where the plugin is not listed. New versions are on the releases page.

## [1.0.8]

### Code Refactoring

* **resource-packs:** let PHP remove the temporary file of an upload, as the Pelican Hub does not accept plugins that delete files

## [1.0.7]

### Bug Fixes

* **profile:** users who only see their own servers and those shared with them now read "All my servers" instead of "All servers", which sounded like the whole panel. What a connection can access stays the same.

### Miscellaneous Chores

* link to the plugin on the Pelican Hub, and get updates from there

## [1.0.6]

Security fixes from two code reviews. Updating is recommended, above all if agents have the admin area.

### Bug Fixes

* **admin:** `admin_write` no longer changes the email of a user, sets a password for a new one, or changes the address of a node or database host. The first could take over an account, the last made the panel send a stored secret to another machine.
* **admin:** `admin_read` and `admin_write` no longer accept `include`, which could show the passwords of databases
* **servers:** `get_server_activity` leaves out details, such as console commands, if the connection does not have their area
* **servers:** a search for `!` works
* **oauth:** allowing an agent requires two-factor authentication to be set up, if the panel does
* **oauth:** failed attempts from an IP address no longer block others from the same one. Renewing tokens is limited per connection instead.
* **oauth:** applications that registered without anyone signing in are removed after a week, and limited in number
* **oauth:** redirect addresses have to be plain ASCII, so the consent page can't show a look-alike name

### Continuous Integration

* pin actions to commits, and test releases only against the released panel

## [1.0.5]

### Features

* **activity:** the activity logs of a server and of the panel mark what an agent did with a robot, show its name on hover, and can be filtered by it

### Bug Fixes

* **resource-packs:** the activity log names the user instead of "System"

## [1.0.4]

### Features

* **profile:** a new token is shown in a dialog, hidden until you reveal it and with a button to copy it, instead of in a notification. The dialog only closes by its button.

## [1.0.3]

**Updating from 1.0.2 or older:** disable the plugin, import the new version, restart the panel, then enable it.
Otherwise PHP mixes the old and the new code and the panel marks the plugin as crashed. If that happened, restart
the panel and enable the plugin. Connections and settings are kept either way.

### Miscellaneous Chores

* spell the PHP namespace `Lennoxdotzip\McpConnect`

## [1.0.2]

### Bug Fixes

* **protocol:** agents are told the real version of the plugin
* **release:** the files in the zip have a real date, so the panel notices the new code after an update

### Miscellaneous Chores

* rename the PHP namespace from `LaGameTV\McpConnect` to `LennoxDotZip\McpConnect`. Plugins that offer their own tools have to use the new name.

## [1.0.1]

### Bug Fixes

* **postgresql:** the list of servers to pick from failed with an error 500, and so did the tool `list_servers`

### Features

* **access:** choosing the admin area selects all servers and explains why, instead of offering a choice that has no effect

## [1.0.0]

### Features

* **oauth:** sign in through the browser with the panel account (OAuth 2.1 with PKCE), or use a personal token
* **profile:** an MCP tab in the profile to connect agents and choose what each one may access
* **roles:** four role permissions decide who has MCP and which parts of it
* **tools:** 55 tools for servers, console, files, backups, databases, schedules, ports, settings, users and the admin area
* **resource-packs:** five more tools if the plugin *Minecraft Resourcepack Provider* is installed
* **extending:** other plugins can offer their own tools
