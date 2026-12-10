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

### Overview

In a multinode deployment, you will:

1. Update the application code on both servers.
2. Choose one server to go first. Check for pending migrations there and apply any that are pending.
3. If the first server applied a new batch, wait for its migration records to replicate. Verify that batch on the second server before applying the same migrations there.
4. If a migration added or removed a replicated table, refresh subscriptions on both servers.

### 1. Update application code on both servers

Run the following on **both servers**:

```bash
cd /var/www/fspbx
git pull
php artisan app:update
```

### 2. Choose the first server

Pick either server to go first. On that server, check for pending migrations.

```bash
php artisan migrate:status
```

**If no migrations are pending, the update is complete.** Skip batch deletion and subscription refresh.

If migrations are pending, run the command below. Keep its output so you can identify exactly which migrations completed in this update.

```bash
php artisan migrate
```

### 3. Update the second server

Use this step only after the first server successfully applied a new batch. The migration records replicate between servers, but the database changes must be applied on each server.

1. Wait for replication. On the second server, run `php artisan migrate:status`. Check that every migration just completed on the first server appears as **Ran** with the same new batch number shown by `php artisan migrate:status` on the first server.
2. On the second server, run `php artisan migrate:delete-last-batch`. It displays the latest batch and asks for confirmation. Compare the batch number and the **full list of migration names** with what just ran on the first server.
3. If any name is missing, extra, or different, or the batch number differs, **answer no and stop**. Check replication and the migration status on both servers before retrying.
4. When the batch and all names match, confirm. This clears the records for that batch so the second server can run the migrations locally. After the command reports success, run `php artisan migrate` on the second server.

### 4. Refresh logical replication subscriptions

If a migration added or removed a replicated table, finish the migrations on both servers. Then run this command on **both servers** so each picks up the updated table list.

```bash
php artisan db:refresh-subscriptions
```

After the first upgrade that introduces Dialplan Templates, let replication finish. Open **Dialplan Templates** on the server whose legacy dialplans you want to keep, or create the first new account there. The next application update can also initialize an empty catalog. If the legacy dialplan folder is already gone at first use, FS PBX loads only the shipped defaults.

Once the catalog replicates, the other server skips its own legacy files. If both updaters find an empty catalog, they both import and a later update removes duplicates after replication catches up.

---

## Examples

### Example 1: You start on Server A

Server A reports no pending migrations. The update is complete on both servers.

### Example 2: You start on Server B

Server B applies two migrations, one of which creates a new replicated table. Wait until Server A shows both migrations in the new batch. At the deletion prompt on Server A, confirm only if its batch number and both names match exactly. Run the migrations on Server A, then refresh subscriptions on both servers to pick up the new table.

---

## Quick reference

| What happened on the first server? | What to do on the second server |
| --- | --- |
| No migrations were pending. | The update is complete. Skip batch deletion and subscription refresh. |
| A new batch completed successfully. | [Verify the replicated batch](#3-update-the-second-server) before confirming deletion. Apply the migrations locally. Refresh subscriptions on both servers if a migration added or removed a replicated table. |
| A migration failed or the displayed batches differ. | Stop and resolve the discrepancy before confirming any deletion. |

---

## Need help?

If you are unsure which server should be treated as the first or second server during an update, remember:

* **First server** = the server where you run `php artisan migrate` first
* **Second server** = the other server

If you get stuck during the update process, please reach out to support.


