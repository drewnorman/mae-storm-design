# Mae Storm Design

WordPress portfolio for Mae Storm Design. A custom plugin manages site content
and editor tools. The theme renders pages with Timber and Twig.

## Local development

Start Podman and connect Traefik to the `local-proxy` network. With Nix flakes
enabled, run the following commands from the project root.

```sh
nix develop
just bootstrap
just dev-up
```

Open [the local site](http://wordpress.mae-storm-design.localhost/).
On a fresh install, run `local/compose.sh exec -T -u www-data wordpress wp mae setup`
in another terminal to create the initial content.

Run `just lint` for code checks, `just test-local` for a smoke test, and
`just dev-down` to stop the stack.

Licensed fonts and WordPress uploads are kept outside Git.
See the [deployment runbook](docs/cutover.md) for image verification, DNS
cutover, and rollback.
