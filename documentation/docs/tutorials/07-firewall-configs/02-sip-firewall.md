---
title: FS PBX SIP Firewall
sidebar_position: 2
description: Check whether FS PBX has blocked an office or phone, restore access, and check or restart the SIP firewall service.
---

# FS PBX SIP Firewall

Open **Status → Firewall** (`/firewall`) to see which IP addresses and networks the PBX currently blocks. The default menu shows this page to superadmins. Blocks apply across all accounts on that server. If several offices or phones share a public IP address, a block can affect all of them.

## Check whether a phone or office is blocked

1. Find the public IP address the phone or office uses to reach the PBX.
2. On **Status → Firewall**, enter that address in **Search** and press **Enter**. You can also search by extension or user agent if you need to identify the device.
3. Check **IP Address** and **Filter** on the matching row. **Extension**, **User Agent**, and **Date** can help you identify what triggered an automatic block. These fields can be blank for a manual block.

If the address has no matching row, clear the search and check whether a listed subnet includes it. For example, a block on `192.0.2.0/24` covers `192.0.2.25`. If you run two PBX servers, check the **Firewall** page on the server the phone is trying to reach.

## How automatic blocking works

The SIP firewall service watches for rejected credentials when phones register or place calls. An automatic block appears in the **Filter** column with one of these labels.

- `sip-auth-fail` means repeated attempts from that address used credentials the PBX rejected.
- `sip-auth-ip` means the request went directly to the PBX’s numeric IP address. The first rejected attempt can trigger a block.
- `sip-invite` means three different call attempts from the same address on one SIP profile timed out before routing within ten minutes. An unanswered ringing phone does not count.

**An INVITE block affects all services on that server**, including the web interface and provisioning. **Profile** shows where the attempts arrived. **Expires** shows when the block ends in your account’s time zone. The first two blocks on the same profile last one hour each. A third block within 24 hours lasts 24 hours. Repeated traffic does not extend an active block.

FS PBX discovers running SIP profiles when the firewall starts, after reconnection and once a day. Restart the SIP firewall to pick up new profiles immediately.

The firewall **whitelists IP addresses and subnets** that have an **Allow** entry in **Advanced → Access Control**. These addresses are exempt from automatic SIP blocks. The firewall also checks for registered phones and recent successful web logins from the same address, which helps protect offices that share a public IP. [Whitelist an office address in Access Control](./03-access-control.md#whitelist-an-office-address)

For a SIP trunk, enter the carrier’s incoming addresses on the gateway’s **Provider IPs** tab. FS PBX adds them to the providers access control list (ACL). [Provider IPs for IP-authenticated trunks](../04-getting-started/11-gateways.md#provider-ips-for-ip-authenticated-trunks)

## Unblock a known phone or office

1. Confirm that the address belongs to the affected site. If a phone is retrying with an old SIP password or the wrong server address, correct its settings first so it can reconnect successfully.
2. Find the address on **Status → Firewall**. Click **Unblock** on its row, then **Unblock** again to confirm. To remove several known blocks together, select their checkboxes and choose **Bulk Actions → Unblock**.
3. Search again to confirm the block is gone. Let the phone retry, then open **Status → Registrations** to confirm the extension is back online.

If you added an address to the ACL after it was blocked, use **Unblock** to clear the existing block. Removing a **sip-invite** row leaves other blocks for that IP in place. Check for another row if access is still blocked.

## Turn abandoned INVITE blocking on or off

INVITE protection is on by default for all accounts. In **Advanced → Default Settings**, search for **invite_enabled** in the **SIP Firewall** category. Disable the row to turn protection off. To turn it back on, enable the row and set **Value** to **true**.

The running firewall checks this setting every 10 seconds. Turning protection off clears temporary **sip-invite** blocks. Authentication protection stays active. If your servers share Default Settings, the change applies to each of them.

## Block an address manually

Choose **Block IP**, enter a single IPv4 address such as `192.0.2.25`, and click **Save**. To block an entire network, enter it in CIDR notation, such as `192.0.2.0/24`. Check the address and range before saving, especially if you administer the PBX from the same network. Search for the address or subnet to confirm it appears as **Blocked**.

## Check or restart the service

Sign in to the affected PBX server using SSH and check the service status.

```bash
sudo systemctl status fspbx-sip-firewall.service --no-pager
```

Look for **active (running)**. If the service is stopped or failed, restart it and check that it comes back up.

```bash
sudo systemctl restart fspbx-sip-firewall.service
systemctl is-active fspbx-sip-firewall.service
```

A successful start returns `active`. Restarting the service keeps existing blocks in place. Use **Unblock** on the Firewall page when you need to restore access.

If the service keeps stopping, read its recent messages.

```bash
sudo journalctl -u fspbx-sip-firewall.service -n 50 --no-pager
```
