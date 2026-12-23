---
id: how-to-update
title: How to update
slug: /updates
sidebar_position: 3
---

# How to update

This guide explains how to update FS PBX in both single-server and multinode deployments.

## Single-server deployments

The steps below apply to **single-server deployments**.

### 1. Pull the latest application updates

Run:

```bash
cd /var/www/fspbx
git pull
```
And then:

```bash
php artisan app:update
```

### 2. Check for pending database migrations

Run:

```bash
php artisan migrate:status
```

If any migrations are pending, apply them with:

```bash
php artisan migrate
```

---

## Multinode deployments

The steps below apply to **multinode deployments** where two servers are configured with **bidirectional logical replication**.

Run each step on **both servers**. The order of the servers does not matter, but finish a step on both before you start the next one.

:::note
These steps are for servers connected with the FS PBX replication script. If you created the subscriptions yourself, run `SELECT subname, suborigin FROM pg_subscription;` on both servers before you update. It must show `none` on both.
:::

### 1. Update the application code

```bash
cd /var/www/fspbx
git pull
```
And then:

```bash
php artisan app:update
```

### 2. Run the migrations

```bash
php artisan migrate
```

Until both servers are migrated, some changes may wait to reach the other server. Nothing is lost. They arrive on their own shortly after you migrate the second server, so don't leave it for long.

If a migration fails, fix the cause and run `php artisan migrate` again on that server. The other server is not affected.

### 3. Refresh the subscriptions

```bash
php artisan db:refresh-subscriptions
```

This adds new tables to replication. It also checks that both servers are receiving each other's changes, and warns you if they are not. Run it after every update, even when there was nothing to migrate.

The update is complete when the command ends with **All done** on both servers.

To check replication at any other time without changing anything, run:

```bash
php artisan db:refresh-subscriptions --dry-run
```

---

## Quick reference

| What you see | What to do |
| --- | --- |
| The second server still lists migrations as pending after the first one finished. | This is expected. Run `php artisan migrate` on the second server. |
| A subscription **keeps failing**. | Run `php artisan migrate` on that server, then refresh again. If it still fails, the PostgreSQL log shows the reason. |
| **The other server is not receiving changes from this server.** | Run `php artisan db:refresh-subscriptions` on the other server. It shows the reason. |
| **The other server does not send these tables**, or this server is missing a table. | One server was refreshed before both were migrated. Run `php artisan migrate` on the server named in the message, then refresh again. |
| **These new tables already had rows on this server.** | Replication works from now on. If an item is missing on one server, delete it and create it again on the server that has it. |
| **The first copy of these tables keeps failing.** | Contact support. Do not empty the table yourself, because that also empties it on the other server. |
| `migrate:delete-last-batch` says it is no longer needed. | Skip it. Each server now keeps its own migration history. |

---

## Need help?

If you get stuck during the update process, please reach out to support.


