---
title: Access Control
sidebar_position: 3
description: Whitelist a trusted office IP address or network in FS PBX and manage it independently of your gateways.
---

# Access Control

Use **Advanced → Access Control** (`/access-controls`) to whitelist trusted IP addresses that belong to an office or another site you manage. The FS PBX SIP Firewall exempts addresses covered by an explicit **Allow** rule from automatic blocking. These lists apply across accounts on the PBX.

## Whitelist an office address

1. Find the public IP address the office phones use to reach your PBX. Several phones behind the same office router can share one address.
2. Open **Advanced → Access Control**. If you already have a list for trusted sites, click its name. Otherwise, click **Create**, enter a **Name** such as `trusted-offices`, and leave **Default Action** set to **Deny**. This setting controls how the list treats addresses that match none of its rules.
3. Under **IP Rules**, add a row. Set **Action** to **Allow** and enter the office address in **IP / CIDR**. For example, `203.0.113.10` covers one address. If the office uses a range of public addresses, enter the assigned range, such as `198.51.100.16/29`.
4. Enter a **Description** such as `North office – primary internet connection`. Add a separate row for a backup connection if it uses a different public IP.
5. Click **Save**. FS PBX requests an ACL reload on the current server. To reapply the saved lists, use **Reload ACL**. On a redundant installation, once the changes appear on the other server, use **Reload ACL** there as well.

If the office was already blocked, open **Status → Firewall**, find its address, and click **Unblock**. The Allow rule protects against future automatic SIP blocks. [Unblock a known phone or office](./02-sip-firewall.md#unblock-a-known-phone-or-office)

## Update or remove a trusted address

Search for the list by name and click **Edit**. Under **IP Rules**, change the address if the office has moved, or remove its row if the site no longer needs access. Click **Save**. If the address still falls within another **Allow** rule, that rule continues to whitelist it.

## Where to put gateway addresses

If an address belongs to a SIP carrier, open **Accounts → Gateways**, edit that gateway, and use **Provider IPs**. FS PBX adds the carrier’s addresses to the `providers` list. Keep office and other independent addresses in their own Access Control list so you can maintain them separately. [Provider IPs for IP-authenticated trunks](../04-getting-started/09-gateways.md#provider-ips-for-ip-authenticated-trunks)
