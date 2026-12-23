# Development

The repository root is the plugin. It only needs PHP; [Bun](https://bun.sh) and Docker are for the tests.

```bash
bun install
bun run panel up      # a throwaway panel with the plugin on http://localhost:8099
bun run test          # end-to-end tests against it
bun run panel sync    # copy changed code into the running panel
bun run panel down
bun run typecheck
bun run release       # dist/mcp-connect-<version>.zip
```

The tests talk to a real panel over HTTP, as a browser and as an MCP client. Only the node (Wings) is
simulated, by `tests/wings.ts` on port 8098. Every run empties the panel's database and fills it again. The
users are `root`, `member` and `outsider`, with the password `password-for-tests`.

Set `PANEL_DB` to `pgsql` or `mariadb` before `bun run panel up` to test with another database than SQLite. CI
runs all three, because each one refuses different queries.

Pint and PHPStan run from a panel checkout, with this repository at `plugins/mcp-connect`:

```bash
cd /path/to/pelican
vendor/bin/pint --test --config plugins/mcp-connect/pint.json plugins/mcp-connect
vendor/bin/phpstan analyse -c plugins/mcp-connect/phpstan.neon
```

## Structure

| Folder | Contents |
|---|---|
| `src/OAuth`, `src/Http` | Sign-in of applications, and the endpoint itself |
| `src/Access` | Roles, areas and settings |
| `src/Mcp` | The protocol, and what a tool is |
| `src/Tools` | The built-in tools by area |
| `src/Integrations` | Tools for other plugins, active if they are installed |
| `src/Panel` | Calls to the panel's API and to the nodes |
| `src/Filament` | Profile tab, consent page and admin page |

`ResourcePackTools` calls classes of another plugin. The tests use that plugin at the commit in
`tests/panel.sh`, and `tests/stubs/resource-pack.php` describes the classes for PHPStan. Update both together.

## Releasing

Update `version` in `plugin.json` and `package.json`, and add a section to `CHANGELOG.md`. Then commit, tag and push, e.g.
`git tag v1.2.3 && git push origin main v1.2.3`. The workflow runs all checks and publishes the zip.
