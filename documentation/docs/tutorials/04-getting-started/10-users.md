---
id: users
title: Users
slug: /getting-started/users
sidebar_position: 10
---

# Users

In FS PBX, a **User** is a person’s login to the web dashboard. Users control **who can sign in**, **what they can see**, and **what they’re allowed to change**.

A User is not the same thing as an Extension.

---

## What a User is (plain English)

A **User** is used for:

* Logging into the **FS PBX web UI**
* Managing settings based on **permissions/roles**
* Accessing user features (depending on your setup), like:

  * voicemail UI
  * call history / recordings access
  * admin pages (extensions, routing, devices, etc.)

Think: **User = web account + permissions**.

---

## Users vs Extensions (most common confusion)

### Extension

* A **phone account** used for calling (SIP registration)
* Has things like: extension number, voicemail box, call routing settings
* Phones and softphones register using **extension credentials**

### User

* A **dashboard login** for a person (admin, receptionist, manager, agent, etc.)
* Has things like: username/email, password, permissions, domain access
* Does **not** need to exist for calling to work

In many setups, you link them together:

* **One User ↔ one Extension** (common)
  But they don’t have to be 1:1.

---

## Do I need to create a User for every phone/extension?

**No.** You only need a User if someone needs to:

* log into the FS PBX dashboard, or
* use web features that require authentication

If a phone is configured manually (or via provisioning) and only needs to place/receive calls, it can work fine with just an Extension.

---

## Why Users matter in a multi-tenant system (Domains)

FS PBX is multi-tenant, so Users are typically tied to:

* a specific **Domain** (tenant/company), and
* a set of **permissions**

This prevents customer A from seeing or editing customer B’s PBX data.

---

## Common types of Users

* **Domain Admin**: manages their own company (extensions, routing, voicemail settings, etc.)
* **Receptionist / Manager**: limited access (directory, call history, recordings, etc.)
* **Call Center Supervisor / Agent**: queue tools and reporting (if enabled)
* **System Admin**: manages the whole platform across Domains (service provider role)

---

## Give someone a web login

First check that [outgoing email](03-email-settings.md) works. Select the **Tenant (aka Domain)** where the person works.

1. Open **Accounts → Users** and click **Create**.
2. On **Basic Info**, enter the person's **First Name**, **Last Name**, and a unique **Email** address they can access. Choose their **Time Zone**.
3. Under **Assigned extension**, select their extension if needed. For example, select **101** for Alex.
4. In **Roles**, choose the access they need. Use **user** for ordinary personal access and **admin** for someone responsible for managing the Tenant. Click **Save**.
5. Open the saved user, choose **Security → Reset Password**, and confirm. Have the user follow the email link to set a password and sign in with their email address.

For a person who already has an extension, you can also open its action menu under **Accounts → Extensions** and choose **Make User** or **Make Admin** when available. Check the resulting user under **Users** and verify the email address and role before sending the password reset.

Have the person check their access in a separate browser session. If Reception needs to look up calls for other extensions, see [Give a receptionist access to Call History](../05-configuration/08-users-and-groups/03-receptionist-call-history.md).
