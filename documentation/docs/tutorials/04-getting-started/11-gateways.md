---
id: gateways
title: Gateways
slug: /getting-started/geteways
sidebar_position: 11
---

# Gateways

In FS PBX, a **Gateway** is how your PBX connects to the outside world—usually to a SIP carrier (VoIP provider) so you can make and receive calls using real phone numbers (DIDs).

If you’re coming from Asterisk: **Gateway ≈ SIP Trunk registration/peer**.

---

## What a Gateway is (plain English)

A Gateway is the PBX’s connection details for a carrier, such as:

* Carrier host / IP / domain
* Username + password (if the trunk registers)
* Transport (UDP/TCP/TLS)
* Codec preferences (optional)
* NAT / keepalive behavior (depending on network)

A Gateway is typically used for:

* **Outbound calling** (PBX → carrier)
* **Inbound calls** (carrier → PBX), usually to your DIDs

---

## Gateway vs DID vs Routing

These often get mixed up:

* **Gateway:** the connection to the provider
* **DID:** the inbound phone number (like (555) 222-0000)
* **Destination / Call Routing:** what happens when a DID is called (extension, ring group, IVR, queue, etc.)

A good mental model:

**Carrier ⇄ Gateway ⇄ FS PBX ⇒ (DID match) ⇒ Destination (IVR/Ring Group/Extension)**

---

## Two common gateway types

### 1) Registration-based trunk (most common)

FS PBX “registers” to the carrier using a username/password.

* Pros: simple, common with ITSPs
* Cons: NAT/keepalive details matter more

### 2) IP-auth trunk (no registration)

Carrier sends calls to your public IP and expects outbound calls from your IP.

* Pros: often more stable, fewer registration issues
* Cons: requires static IP and provider-side configuration

### Provider IPs for IP-authenticated trunks

For **every IP-authenticated trunk**, add the provider's incoming SIP addresses to the gateway's **Provider IPs** tab. FS PBX uses these entries to populate the **providers** access control list (ACL), which allows inbound calls from that provider.

1. Open the gateway and select **Provider IPs**.
2. Click **Add Item** and enter an address or CIDR range in **IP / CIDR**.
3. Add a separate row for every incoming SIP address or range supplied by the provider, including any failover sources.
4. Click **Save**. FS PBX updates the providers ACL and reloads it on the server you are using.

**Proxy** specifies where FS PBX sends calls. **Provider IPs** specifies where the provider sends calls from, so entering a proxy alone does not complete inbound setup. Use the provider's published incoming SIP addresses here; your PBX's public IP belongs in the provider's account configuration.

On redundant installations, apply and verify the provider ACL on every server that may receive incoming calls.

---

## Do I need a Gateway for internal calling?

**No.** Extensions can call each other with no gateways at all.

You only need a Gateway when you want:

* outbound calling to PSTN (regular phone numbers)
* inbound DIDs from a provider

---

## Multi-tenant notes (Domains)

In a multi-tenant FS PBX system, you can design gateways in a few ways:

### Per-domain gateways (most common for hosting)

Each Domain/customer has their own carrier trunk(s).

* Cleaner separation
* Easier per-customer billing and caller ID control

### Shared gateways (common for internal enterprise)

Multiple Domains share one or more carrier connections.

* Simpler carrier management
* Requires more careful **caller ID**, **DID mapping**, and **routing** so calls land in the correct Domain

---

## Connect your first carrier

Start with the [Trunk Providers guides](/docs/category/trunk-providers/) for your carrier's settings. [VoIP.ms](../05-configuration/02-trunk-providers/01-voipms.md) shows a registration-based connection. [Telnyx](../05-configuration/02-trunk-providers/05-telnyx.md) shows an IP-authenticated connection.

1. Select the **Tenant (aka Domain)** that will use the trunk. Open **Accounts → Gateways** and click **Create**. The default menu shows this page to superadmins.
2. On **Settings**, enter a recognizable **Gateway** name and turn on **Gateway Enabled**. In **Proxy**, enter the carrier's SIP hostname or IP address. A typical carrier connection uses **SIP Profile** `external` and **Context** `public`.
3. Set **Register** to **True** for a registration-based trunk and enter the carrier's **Username** and **Password**. For IP authentication, choose **False**, authorize the PBX's public address with the carrier and fill in [Provider IPs](#provider-ips-for-ip-authenticated-trunks).
4. Under **Advanced**, check **Domain**. Select the intended Tenant or choose **Global** only for a shared gateway. Apply the additional settings from the carrier guide and click **Save**.

## Check the connection

Return to **Accounts → Gateways**. For an enabled gateway that should run on this server, check **Status** for **Running**. If it shows **Stopped**, use **Start** on the gateway's row.

| Trunk type | What to check in **State** |
| --- | --- |
| Registration-based | Look for **Registered**. If registration fails, check the proxy and the trunk credentials supplied by your carrier. |
| IP-authenticated | **Registration disabled** is expected when the carrier authenticates by IP. Verify delivery with incoming and outgoing calls. |

## Finish setting up calls

1. In the carrier portal, send the public number to the trunk or PBX address. In FS PBX, route that [phone number](12-phone-numbers.md) to Reception.
2. Choose the [caller ID](13-setting-up-caller-id.md) that the carrier should present.
3. Create an [outbound route](14-outbound-routes.md) for the numbers users will dial.
4. [Test a call in both directions](15-making-your-first-external-call.md).
