# Security Policy

## Reporting a vulnerability

**Please don't report vulnerabilities in public issues.**
Report them through [the official contact page](https://flus.fr/contact) (preferred) or through [GitHub's private vulnerability reporting](https://github.com/flusio/Flus/security/advisories/new).
You can write to me in French or in English.

Please include in your report:

- the steps to reproduce the issue;
- its impact (what an attacker can do, and under which conditions);
- the version or the commit you tested.

If you found the vulnerability with an AI tool, please tell me which one: other people using it are likely to find the same issue, so it helps me prioritise the fix.

## Testing

Please test against your own instance, not against [flus.fr](https://flus.fr) or any other public instance.
See [the documentation](/docs/development.md) to set up a local environment.

## Supported versions

Only the latest release receives security fixes.

## Contributing security fixes

Unless I ask you to, please don't open a pull request: it would disclose the vulnerability publicly before the fix is released.
You can attach a patch to your report instead, so I can take a look at it.
