---
id: domains-multitenancy-101
title: Understanding Domains
slug: /getting-started/domains-multitenancy-101/
sidebar_position: 4
---

# Understanding Domains

A **Tenant (aka Domain)** keeps one company's extensions, phone numbers, voicemail, users, and call routing together. A single FS PBX server can serve several Tenants. If you're setting up one company, you can use the Tenant you created in [First Login and Your First Tenant (aka Domain)](01-first-login-and-your-first-account.md).

## Which Tenant am I working in?

Look at the top right of the dashboard. On a large screen, click the full Tenant name to switch. If the name is hidden, use the globe icon. In **Select account**, search by the friendly label or the domain name.

For example, open **Account Settings → General** and check **Account Name** for `Acme Office` and **Domain** for `acme.example.com`. Select the right Tenant before creating an extension, adding a phone, or routing a number.

## Can two companies both have extension 100?

Yes. The SIP domain tells FS PBX which Tenant owns each registration. Both companies can use the same PBX server address.

| Setting | Acme Office | Bravo Office |
| --- | --- | --- |
| SIP server | `pbx.example.com` | `pbx.example.com` |
| SIP domain (realm) | `acme.example.com` | `bravo.example.com` |
| Reception | Extension **100** | Extension **100** |
| Main number | `+12025550100` | `+12025550102` |
| Incoming destination | Sales ring group **600** | Reception **100** |

Each phone needs the SIP credentials for its own Tenant. Calling **100** from Acme reaches Acme's Reception. Dialing Bravo's public number from outside reaches Bravo's Reception.

Within one Tenant, give extensions and ring groups different numbers. For example, Acme's extension **100** can have mailbox **100** and belong to ring group **600**.

## What can be shared?

- **Web access.** Users normally work within their own Tenant. Administrators with access to multiple Tenants can switch between them. [Set up users](10-users.md)
- **Carrier connections.** Use a dedicated [gateway](11-gateways.md) for a Tenant with its own carrier, or a shared gateway when several Tenants use the same connection. Verify each Tenant's [caller ID](13-setting-up-caller-id.md) and [outbound routes](14-outbound-routes.md).
- **Incoming numbers.** Route each [phone number](12-phone-numbers.md) to its intended Tenant and destination. If a call reaches the wrong office, check the number's routing and the answering phone's SIP domain.

With the correct Tenant selected, [create your first extension](05-create-your-first-extension.md).
