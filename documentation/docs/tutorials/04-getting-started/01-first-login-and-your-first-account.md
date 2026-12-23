---
id: first-login-and-your-first-account
title: First Login and Your First Tenant (aka Domain)
slug: /getting-started/first-login-and-your-first-account/
sidebar_position: 1
---

# First Login and Your First Tenant (aka Domain)

After installing FS PBX, sign in with the generated administrator credentials and create your first **Tenant (aka Domain)**.

A Tenant groups the extensions, phone numbers, and settings for one company or customer. A **user** is a person's web login. Creating a Tenant does not create a user.

## Before you begin

:::important Required post-installation setup
Before signing in, configure the web URL and session settings to prevent URL-related 419 errors and set up a Let's Encrypt certificate for the web server. After signing in, redundant installations must also select a scheduled-job owner. Follow the [required steps after installation](/docs/installation/#required-steps-after-installation) in that order before putting the system into service.
:::

Have these ready:

- A completed [FS PBX installation](/docs/installation/).
- The **Login URL**, **Username**, and **Password** printed at the end of installation.
- A display name for the Tenant and a domain name for its phones.
- Access to an email service for password resets and notifications. You will configure it below.

## 1. Sign in for the first time

1. Open the HTTPS web address configured during post-installation setup.
2. Enter the generated username and password. The username is an email address; enter it exactly as printed.
3. Confirm that the FS PBX dashboard opens.

The installer initially uses a self-signed web certificate. Replace it as part of the required [Let's Encrypt web certificate setup](/docs/configuration/web-server/lets-encrypt/). That guide also covers the application URL and session settings when changing from an IP address to a hostname.

If you lost the generated password, use [How to Reset Superadmin Password](/docs/configuration/users-and-groups/how-to-reset-superadmin-password/). You do not need to reinstall FS PBX to recover administrator access. For **419 — Page Expired**, follow the [419 troubleshooting guide](/docs/troubleshooting/error-419/).

### Select a job owner for redundant installations

Once signed in, open **Advanced → System Settings → Scheduled Jobs** and follow [Scheduled Job Server Setup](/docs/configuration/scheduled-jobs/server-ownership/). Select the owner and confirm that both servers show the same **Job owner** before continuing. Skip this step for a single-server installation.

### Understand the initial Admin Domain

A fresh installation creates a Tenant named **Admin Domain** and a **superadmin** user who can manage the server and all its Tenants.

A remote phone can register an extension in **Admin Domain** using `admin.localhost` as its **SIP domain (realm)**. Set the phone's **SIP server** or **outbound proxy** to a hostname or IP address it can reach, such as `pbx.example.com`. The realm identifies the Tenant. The server or proxy tells the phone where to send its registration.

In this example, you'll keep **Admin Domain** for server administration and create a separate Tenant for your business.

## 2. Set your administrator email and password

1. While **Admin Domain** is selected, open **Users** and edit the administrator user you signed in with.
2. In **Basic Info**, enter your **First Name**, **Last Name**, and an **Email** address you control. Keep the existing superadmin role, then click **Save**.
3. Follow [Configure Email Settings](/docs/getting-started/email-settings/) to set up outgoing mail. Keep your administrator session open while doing this, and use your updated user when testing password-reset delivery.
4. Reopen the user, select **Security**, and click **Reset Password**. Confirm the request.
5. Open the reset email and use its link to choose your own password.
6. Sign in again using your updated email address and new password.

**Check:** the reset email arrives at your own address, and the new credentials open the dashboard. If the email does not arrive, use the checks in the email guide before signing out of your working session.

Once email delivery works, you can also enable the [email login challenge](/docs/configuration/enable-2fa/).

## 3. Create a Tenant (aka Domain)

Open **Domains** and click **Create**. The form is titled **Create New Domain**.

| Field | What to enter |
| --- | --- |
| **Domain Label** | The Tenant name shown in the top navigation, such as `Acme Office`. |
| **Domain Name** | A unique SIP domain for the Tenant, such as `acme.example.com`. Enter your own domain without `https://`, a path, or a port. |
| **Status** | Keep enabled. |

Click **Save**. The new Tenant should appear in **Domains** with its label and domain name.

Creating a Tenant does not create DNS records or issue a certificate. If phones will connect directly to `acme.example.com`, arrange DNS so that name resolves to the intended PBX address. Use a certificate covering the hostname for services that require a trusted certificate.

### Which name goes where?

| Name | Purpose | Example |
| --- | --- | --- |
| Web address | Where an administrator signs into FS PBX. | `https://pbx.example.com` |
| SIP domain (realm) | Identifies the Tenant that owns the extension. | `acme.example.com` |
| SIP server or proxy | The reachable hostname or IP a phone connects to. | `pbx.example.com` |

The SIP domain and server can use the same hostname. If they differ, use the **Domain** shown under the extension's **SIP Credentials** as the realm and enter the reachable server or proxy separately.

See [Understanding Domains](04-domains-multitenancy-101.md) for more about how FS PBX keeps Tenants separate.

## 4. Switch to the new Tenant

Creating a Tenant does not select it automatically.

1. On a large screen, click the **full name of the current Tenant** (initially **Admin Domain**) at the top right, next to your username. If the name is hidden, click the **globe icon** in the same spot.
2. In **Select account**, search for the Tenant by its **Domain Label** or **Domain Name**.
3. Select the new Tenant, such as **Acme Office**, and wait for the page to reload.
4. Open **Account Settings → General**. Confirm that **Account Name** and **Domain** match the Tenant you selected.

Check the selected Tenant before adding extensions, users, or phone numbers. Anything you add while **Admin Domain** is selected belongs to that Tenant.

## 5. Set the Tenant's regional preferences

Open **Account Settings → General** for the new Tenant.

1. Keep **Account Status** enabled.
2. Under **Regional**, select the Tenant's **Time Zone** and **Language**.
3. Click **Save**.
4. If you changed the language, sign out and back in, then select the Tenant again.

An empty regional selection inherits the system default. The Tenant's language applies to everyone using its web interface. You can set the language callers hear separately in [Language Settings and Sounds](/docs/getting-started/language-settings/).

## 6. Continue with phones and calling

Your Tenant is ready when you can select it, reopen **Account Settings**, and see the saved name and regional preferences.

Continue in this order:

1. Configure [Network Addresses](/docs/getting-started/network-settings/) before registering phones or connecting a carrier.
2. [Create two extensions](05-create-your-first-extension.md). Connect a [softphone](06-register-your-first-softphone.md) or [desk phone](09-devices.md) to each one.
3. [Check registrations](07-understanding-registrations.md), test an internal call with two-way audio and set up [voicemail](08-voicemail-basics.md).
4. Connect your [gateway](11-gateways.md), route your [phone number](12-phone-numbers.md) and configure [caller ID](13-setting-up-caller-id.md) and [outbound routes](14-outbound-routes.md).
5. [Test external calls](15-making-your-first-external-call.md) and review the [go-live checklist](16-before-going-live.md).

You can use your superadmin login to finish setup. Create additional [Users](/docs/getting-started/users/) when other people need web access; a web user is not required for every phone.
