# Changelog

All notable changes to this project will be documented in this file. Entries are grouped by
[Conventional Commits](https://www.conventionalcommits.org/en/v1.0.0/) type, and the project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
