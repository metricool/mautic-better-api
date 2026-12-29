# Better API for Mautic

[![CI](https://github.com/metricool/mautic-better-api/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/metricool/mautic-better-api/actions/workflows/ci.yml)

A Mautic plugin that gives every API credential a role and an owner.

## What it does

- **An Administrator chooses the role of an API credential**, when they create it and when they edit it. A new credential has no default role, so the choice is always made on purpose.
- **Every credential can have an owner**, who is a Mautic user. A new credential belongs to its creator until an Administrator chooses somebody else or nobody. The owner does not change what the credential can do.
- **The list of credentials shows the role and the owner.** Only an Administrator sees the role.
- **A role that a credential uses is not deleted.** Mautic says which credentials use it, so they can get another role first.
- Mautic's audit log records each new role and owner, with the value before and after.

## Good to know

- The role applies when a credential signs in with its own keys (the client credentials grant of OAuth 2). A person who signs in through a credential keeps their own role.
- A change of role applies at once, also to tokens the credential already has. Its keys stay the same.
- A user who is not an Administrator sees Mautic's own form. Their new credentials have their own role, as in Mautic without the plugin.
- When an owner is deleted, the credential stays and has no owner.
- Credentials that existed before the plugin keep their role and start without an owner.

## Requirements

- Mautic 7.2 or later.
- PHP 8.2, 8.3 or 8.4.
- MySQL or MariaDB.
- The plugin's table, which Mautic creates when it reloads its plugins. Until then the role works and the owner is hidden.

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).
