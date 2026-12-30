# Configuration and privacy

> **Former Python application:** This page describes “PersonalNewsHost”, the predecessor of autonewshost (tag `python-0.2`, folder `legacy/`). It does **not** apply to the WordPress plugin and is no longer maintained. Current documentation (German): [plugin documentation](../../README.md).

**Language:** [Deutsch](../konfiguration.md) · English

## Public defaults and private configuration

PersonalNewsHost distinguishes between **public starter settings** and **private production settings**.

- `config.json` in the repository is public and provides defaults and a fallback when no private secret is configured. There is no copy under `docs/` since issue #61: the public output (GitHub Pages, preview) contains neither an admin/settings page nor a configuration file.
- `PERSONALNEWSHOST_CONFIG` is an encrypted GitHub Actions secret containing your JSON configuration. The production workflow prefers it over public defaults.
- GitHub does not allow reading back a stored Actions secret. **Download and keep a private JSON backup** before saving.
- `TELEGRAM_BOT_TOKEN` and `TELEGRAM_CHAT_ID` must be separate Actions secrets. Never include credentials in public JSON files.

## Getting started

1. Open the settings page of the local service at `http://127.0.0.1:8444/` (port `PNH_ADMIN_PORT`, bind `PNH_ADMIN_BIND`) and sign in with `ADMIN_USER` and `ADMIN_PASSWORD_HASH`. GitHub Pages does not serve this page.
2. Review the RSS feeds and other settings loaded from the service configuration (`config.json`).
3. Download a local JSON backup.
4. Create a [fine-grained GitHub personal access token](https://github.com/settings/personal-access-tokens/new) limited to your repository with **Secrets: Read and write** permission. Image uploads additionally require **Contents: Read and write**.
5. Confirm the save operation and choose **Save to GitHub**. The browser encrypts the configuration before uploading it as `PERSONALNEWSHOST_CONFIG`.
6. Run the [news workflow](https://github.com/ploeffler/autonewshost/actions/workflows/news.yml) manually to verify production.

**Important:** The settings page cannot retrieve the saved secret. Reimport your JSON backup for future changes. The browser-based save flow still requires end-to-end verification with a real token.

## Configuration keys

| Key | Purpose |
| --- | --- |
| `feeds` | HTTPS RSS feed URLs |
| `max_items` | Stories per broadcast |
| `editorial.style` | News writing style (`classic` by default) |
| `media.mode` | Media selection (`images_and_videos` by default) |
| `presenter_settings` | Presenter, voice, scenes and lip-sync settings |
| `automation.enabled` | Enable or disable automatic generation |
| `automation.interval_hours` | Interval between scheduled broadcasts |
| `automation.timezone` | IANA time zone, e.g. `Europe/Vienna` |
| `telegram.enabled` | Enable Telegram publishing |

Scheduled GitHub Actions checks run approximately once per hour, but execution times are not guaranteed. Manual runs remain possible.

## Forks, security and costs

Forks do **not** inherit the upstream repository's Actions secrets. Uploaded images and public repository files are visible to others. Never paste tokens into chats, issues or public files.

The free CPU version targets **€0 additional monthly cost**, subject to GitHub free quotas and third-party terms. Paid GPU services are not enabled by default. Before replacing older public configuration files with neutral defaults, first back up the current settings and save them privately to avoid losing working configuration.
