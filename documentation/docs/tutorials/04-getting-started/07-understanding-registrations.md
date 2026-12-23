---
id: understanding-registrations
title: Understanding Registrations
slug: /getting-started/understanding-registrations/
sidebar_position: 7
---

# Understanding Registrations

A SIP registration tells FS PBX where to ring a phone for an extension. An extension can have several registrations, for example a desk phone and a softphone, or none if all its phones are offline.

## Find a phone

1. Select the **Tenant (aka Domain)** that owns the extension.
2. Open **Status → Registrations**. Enter the extension number in **Search** and press **Enter**. You can also search by phone model or IP address.
3. Match **User** and **Agent** to the phone you expect. Click **Refresh** after reconnecting a phone.
4. If you have **Show global**, use it to check the **Domain** column when the same extension number exists in several Tenants. Click **Show local** to return to the selected Tenant.

For a quick check, open **Accounts → Extensions**. Click the green number beside an extension to see the registered devices, remote addresses, connection types and expiry times. A gray circle means no registration is shown.

## Read a registration

| Column | What it tells you |
| --- | --- |
| **User** | The phone's SIP identity, usually including the extension number. |
| **Agent** | The model or application reported by the phone. Use it to distinguish two phones on the same extension. |
| **LAN IP** and **WAN IP** | The local and public addresses when available. Several phones in one office can share the same WAN IP. |
| **Port** | The port associated with this phone's registration. Use the PBX's listening port when configuring a new phone. |
| **Status** and **Exp Sec** | The reported state and seconds left on the registration. Phones normally renew before expiry. A disconnected phone may remain listed until then. |
| **Ping** | A response time when available. To check voice quality, place a call. |
| **SIP Profile** | The PBX profile that accepted the registration, normally `internal` for extensions. |

## If a phone is missing or calls fail

| What you see | What to check |
| --- | --- |
| No row for the phone | Clear the search, refresh and verify the selected Tenant. Check the phone's server, port, transport and **Domain** against [the softphone example](06-register-your-first-softphone.md). On a redundant installation, check the server the phone contacted. |
| The phone keeps reporting an authentication error | Check **SIP Credentials → Show** for that extension. Correct the username, password and realm before retrying. If the site is blocked, follow the [SIP Firewall guide](../07-firewall-configs/02-sip-firewall.md). |
| **Devices → Last Contact** is recent but there is no registration | The phone reached the provisioning service. Check its assigned line, then follow the [provisioning checks](../06-phone-provisioning/01-overview.md#troubleshooting). |
| The phone is listed but does not ring | Call it from another extension. Check Do Not Disturb and forwarding, then [follow the call in Call History](../09-troubleshooting/03-call-history.md). |
| Calls connect with one-way audio | Check the phone's audio devices and the [network and media settings](02-network-settings.md#test-real-calls). |

Carrier connections appear under [Accounts → Gateways](11-gateways.md). Once both extensions can call each other, [set up voicemail](08-voicemail-basics.md).
