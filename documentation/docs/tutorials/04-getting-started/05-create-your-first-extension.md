---
id: create-your-first-extension
title: Create Your First Extension
slug: /getting-started/create-your-first-extension/
sidebar_position: 5
---

# Create Your First Extension

An extension is an internal number you can assign to a person or a phone. In this example you'll create **100** for Reception and **101** for Alex so you can test calling before connecting a carrier.

## Add Reception

1. Select the **Tenant (aka Domain)** that will own the phones. For a new installation, follow [First Login and Your First Tenant (aka Domain)](01-first-login-and-your-first-account.md).
2. Open **Accounts → Extensions** and click **Create**.
3. On **Basic Info**, enter the following details.

   | Field | What to enter |
   | --- | --- |
   | **First Name** | Optional. Enter `Reception` for this example. |
   | **Last Name** | Optional. Leave it blank for Reception. |
   | **Extension** | Use `100` if available, or keep the suggested number. If you cannot edit it, use the assigned number in the following steps. |
   | **Email** | The address for voicemail notifications, if needed. |
   | **Description** | An optional note such as `Front desk`. |

4. Click **Save**. The extension opens for editing.

![Basic Info fields for a new extension](/img/screenshots/extension-basic-info.png)

Repeat the steps for **Alex** with a different available number, such as **101**. A [web user](10-users.md) is optional for someone who only needs to make calls.

## Find the phone's sign-in details

Edit **100**, select **SIP Credentials**, and click **Show**. Copy the **Domain**, **Username** and **Password** for that phone. Each extension has its own SIP password.

![Domain, username and password on the SIP Credentials tab](/img/screenshots/extension-sip-credentials.png)

The **Domain** is the Tenant's SIP realm. An extension in **Admin Domain** can use `admin.localhost` as its realm with a separate, reachable **SIP server** or **outbound proxy**.

## Connect both phones

- For a software phone, follow [Register Your First Softphone](06-register-your-first-softphone.md).
- For a supported desk phone, follow [Phone Provisioning](../06-phone-provisioning/01-overview.md).

On **Extensions**, click the green device count beside each extension to [check its registration](07-understanding-registrations.md). Call **101** from **100**, answer and speak in both directions. Then call **100** from **101**. Once that works, continue with [Voicemail Basics](08-voicemail-basics.md).
