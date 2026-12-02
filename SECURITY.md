# Security Policy

Password Swordfish Project generates and stores passwords, so security reports
are taken seriously and handled with priority.

## Supported versions

Only the **latest release** receives security fixes. A fix is published as
a new release (for example 1.0.1 after 1.0.0); please update to it.

| Version | Supported |
|---|---|
| latest release | yes |
| older releases | no |

## Reporting a vulnerability

**Please do not open a public issue for security problems.**

Use GitHub's private vulnerability reporting instead:

1. Open the repository on GitHub.
2. Go to the **Security** tab.
3. Click **Report a vulnerability** and describe the problem.

Helpful details:

- affected version
- steps to reproduce
- what an attacker could achieve
- a suggested fix, if you have one

You will receive an answer as soon as possible. Please give the maintainer
reasonable time to fix the problem before you talk about it in public. Once a
fix is available, the report will be published as a security advisory
together with credit to the reporter (unless you prefer to stay anonymous).

## Scope

In scope:

- the application code in this repository
- the bundled third-party components in `/vendor`, as far as their
  integration is concerned

Out of scope:

- vulnerabilities of the web server, PHP, the database or the hosting
  environment of an individual installation
- attacks that require access to the server's file system or configuration
- installations of modified versions
