# Opus

A structured model of a musical composition that AI agents can read over MCP.

Opus works with musical ideas (sections, motifs, constraints and how they relate) instead of raw notes. The aim is for agents to propose changes to that model, and for the result to be rendered in a DAW through the DAW's own MCP server. [PRD.md](PRD.md) has the full design.

## Status

Early. What exists today:

- Models and migrations for projects, sections, motifs, motif appearances, transformations, constraints and provenance records
- A read-only MCP server, `composition`, with one resource each for sections, motifs, constraints and provenance
- Account pages from the Laravel starter kit

Editing the composition, previews and DAW rendering are design only.

## Setup

Requires PHP 8.4 or newer, Composer and Node.js. The default database is SQLite.

```sh
composer setup
composer dev
```

## MCP server

```sh
php artisan mcp:start composition
```

Resources use URIs such as `composition://project/{projectId}/motifs`.

## Tests

```sh
php artisan test
```

`composer test` also runs the code style check and static analysis first.
