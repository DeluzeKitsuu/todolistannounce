<div align="center">
  <img src="./icon.jpg" alt="Todolist Announce Icon" width="110" height="110" style="border-radius: 18px;" />
  <h1>Todolist Announce</h1>
  <p>
    A Pterodactyl Blueprint extension that brings global <strong>Admin Announcements</strong> and a personal <strong>To-Do List</strong> to the client dashboard, complete with <strong>Discord OAuth2</strong> linking, instant <strong>Bot DM notifications</strong>, and automated <strong>3-day, 2-day, and 1-day</strong> expiration reminders.
  </p>

  <p>
    <img src="https://img.shields.io/badge/Version-2.0.0-06b6d4?style=for-the-badge" alt="Version 3.0.0" />
    <img src="https://img.shields.io/badge/Blueprint-beta--2026--08-6366f1?style=for-the-badge" alt="Blueprint Target" />
    <img src="https://img.shields.io/badge/License-MIT-10b981?style=for-the-badge" alt="MIT License" />
  </p>
</div>

---

## ✨ Features

- **📢 Global Admin Announcements**
  - Broadcast important updates directly at the top of the Pterodactyl client dashboard.
  - Supports four color-coded alert styles: `info`, `warning`, `danger`, and `success`.
  - Optional expiration timestamp to automatically hide outdated announcements.
  - Create, edit, and delete announcements directly from the dashboard UI (Admin-only).

- **✅ Per-User Personal To-Do List**
  - Private task management scoped individually to each panel user.
  - Priority tagging (`Low`, `Medium`, `High`), completion toggles, status filters, and optional deadlines.
  - Automatic cleanup of expired tasks.

- **🤖 Discord Bot DM Integration**
  - Users can link or unlink their Discord account in one click via **Discord OAuth2**.
  - Sends an instant Discord DM confirmation whenever a new task is created.

- **⏰ Automated Expiration Reminders (Zero Manual Crontab)**
  - Automatically sends Discord DM reminders at **3 days**, **2 days**, and **1 day** before a task's deadline.
  - Runs natively via Pterodactyl's built-in Laravel scheduler (`everyFiveMinutes()`), requiring **no manual crontab configuration**.

---

## 📋 Requirements

- **Pterodactyl Panel** (`v1.11+`) with standard Laravel scheduler cron job active (`* * * * * php /var/www/pterodactyl/artisan schedule:run`)
- **Blueprint Framework** (`beta-2026-08` or compatible)
- A **Discord Application & Bot** (optional, required only for Discord DM notifications)

---

## 🚀 Installation

1. Download the latest `todolistannounce.blueprint` file from the [Releases](https://github.com/DeluzeKitsuu/todolistannounce/releases) page.
2. Upload `todolistannounce.blueprint` to your Pterodactyl root directory (`/var/www/pterodactyl`).
3. Navigate to your Pterodactyl directory and install the extension using Blueprint:
   ```bash
   cd /var/www/pterodactyl
   blueprint -install todolistannounce
