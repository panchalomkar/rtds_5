# local_oauth2company — OAuth2 Auto Company Assignment

A Moodle local plugin (compatible with **Moodle 4.1 and 5.0**) that
automatically assigns users to an IOMAD company when they log in via OAuth2
(Google, Microsoft, ADFS, Okta, etc.).

---

## Features

| Feature | Detail |
|---|---|
| Auto-assignment on login | Fires on every `user_loggedin` event |
| Auto-assignment on account creation | Also fires on `user_created` so new accounts are assigned immediately |
| Default company ID | Configurable — set to `-2` or any valid IOMAD company ID |
| Per-issuer mapping | Map specific OAuth2 issuers to different companies via JSON |
| Issuer allow-list | Restrict the plugin to specific OAuth2 providers |
| First-login-only mode | Skip assignment if the user is already a company member |
| IOMAD API integration | Uses `iomad::assign_user_to_company()` when available; falls back to direct DB |
| Assignment log | Optional DB table `local_oauth2company_log` |
| GDPR/Privacy API | Full `core_privacy` provider implementation |
| Admin log viewer | `/local/oauth2company/report.php` |

---

## Requirements

- Moodle **4.1+** (tested through 5.0)
- IOMAD installed at `local/iomad` (optional but recommended; direct DB fallback available)
- PHP 7.4+

---

## Installation

1. Copy (or unzip) the `local_oauth2company` folder to `<moodle_root>/local/`.
2. Log in as admin and visit **Site Administration → Notifications** to run the installer.
3. Go to **Site Administration → Plugins → Local plugins → OAuth2 Auto Company Assignment**.
4. Configure the settings (see below).

---

## Configuration

| Setting | Default | Description |
|---|---|---|
| Enable plugin | ✓ | Master on/off switch |
| Default company ID | `-2` | IOMAD company ID to assign users to |
| Allowed OAuth2 issuer IDs | *(empty = all)* | Comma-separated issuer IDs, e.g. `1,3` |
| Assign on first login only | ✓ | Skip users already in a company |
| Issuer → Company mapping | *(empty)* | JSON map, e.g. `{"1": 5, "2": 12}` |
| Log assignments | ✓ | Write to `local_oauth2company_log` |

### Finding your IOMAD company ID

In Moodle: **Site Administration → IOMAD → Manage companies** → click a company → note the `id` in the URL.

### Finding your OAuth2 issuer ID

In Moodle: **Site Administration → Server → OAuth 2 services** → note the `id` in the URL for each issuer.

---

## How it works

```
User logs in via OAuth2
        │
        ▼
user_loggedin event fires
        │
        ▼
auth_observer::user_loggedin()
        │
        ▼
company_manager::maybe_assign_company()
   ├── Plugin enabled?
   ├── User auth == 'oauth2'?
   ├── Issuer in allow-list?
   ├── Resolve company ID (map → default)
   ├── Only-first-login: already has company?
   └── assign_user_to_company()
            ├── IOMAD API available? → iomad::assign_user_to_company()
            └── Fallback → direct INSERT into company_users
```

---

## Log Viewer

Visit `/local/oauth2company/report.php` (requires `moodle/site:config`).

---

## Moodle Version Compatibility

| Moodle version | Status |
|---|---|
| 4.1 (LTS) | ✅ Supported |
| 4.2 | ✅ Supported |
| 4.3 | ✅ Supported |
| 4.4 | ✅ Supported |
| 4.5 (LTS) | ✅ Supported |
| 5.0 | ✅ Supported |

---

## License

GNU GPL v3 or later — https://www.gnu.org/licenses/gpl-3.0.html
