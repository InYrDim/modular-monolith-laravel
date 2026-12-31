# Documentation

Laravel 13 + Inertia v3 + React 19, organized as a modular monolith. Start with the row that matches what you want to do.

| I want to…                                                                   | Read                                                |
| ---------------------------------------------------------------------------- | --------------------------------------------------- |
| Install and run the project, or fix a broken setup                           | [installation.md](installation.md)                  |
| Turn this template into a new product (once, before any code)                | [getting-started.md](getting-started.md)            |
| Understand or change login, registration, Google login, 2FA, passkeys        | [authentication.md](authentication.md)              |
| Choose one organization or tenants, add a role, protect a page, invite users | [roles-and-tenants.md](roles-and-tenants.md)        |
| Decide where code belongs, add a module, connect two modules                 | [architecture/modules.md](architecture/modules.md)  |
| Follow the conventions for controllers, queries, pages, tests                | [best-practices.md](best-practices.md)              |
| Take a feature from idea to merged PR                                        | [sdlc.md](sdlc.md)                                  |
| Split work across several AI agents                                          | [agent-orchestration.md](agent-orchestration.md)    |
| See two modules working together (`Billing` reading `Identity`)              | [Worked example](getting-started.md#worked-example) |

## Reading order for a new team member

1. [installation.md](installation.md): get the app running and log in.
2. [architecture/modules.md](architecture/modules.md): learn the boundaries the tests enforce.
3. [authentication.md](authentication.md): the one module that ships with the template, and a model for the next one.
4. [roles-and-tenants.md](roles-and-tenants.md): who may do what, how to check it, and how tenants stay apart.
5. [best-practices.md](best-practices.md): before opening the first PR.

## For AI agents

Agents get the same information through the `modular-monolith-guide` skill, which points at these pages. The binding rules live in `.ai/rules/`. Each topic has one home, so change the page here rather than copying its content into a skill.
