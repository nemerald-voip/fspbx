---
id: caller-name-lookup
title: Caller Name Lookup (CNAM)
slug: /configuration/caller-name-lookup/
sidebar_position: 24
---

# Show a caller’s name on incoming calls

**Caller name lookup (CNAM)** lets FS PBX look up an incoming caller’s name through **Telnyx** or **Bandwidth**. For example, Reception can see **Oak Street Dental** on the ringing phone even if the carrier sends only a number. Your outbound caller ID stays the same.

:::important
The following steps are for a **superadmin**. The shared inbound rule can send caller numbers from **all accounts** to your provider. Confirm the scope and lookup charges before enabling it.
:::

## Enter the provider credentials

Choose one provider. Both integrations accept North American numbers such as `2125550123` or `+12125550123`. Other services, such as BulkVS or OpenCNAM, require a custom integration.

| Service | Name | Value |
| --- | --- | --- |
| [Telnyx Number Lookup](https://developers.telnyx.com/docs/identity/number-lookup) | `telnyx_api_key` | Your Telnyx API key for standard US caller name lookup. |
| Bandwidth | `bandwidth_cnam_company_id` | The numeric company ID from Bandwidth. |
| Bandwidth | `bandwidth_cnam_password` | The password Bandwidth supplied for CNAM lookup. |

For Bandwidth, ask your account manager to enable [CNAM Per DIP](https://dev.bandwidth.com/docs/voice/cnam-per-dip/) for US and Canadian numbers.

1. Open **Advanced → Variables**. Search for each **Name** listed for your provider. Edit the existing variable or click **New variable** if it’s missing.
2. For a new variable, choose **Defaults** under **Category** and **Set** under **Command**. Leave **Hostname** blank to use the same credentials on all servers.
3. Enter the **Name** exactly as shown and paste the credential into **Value**. Turn on **Enabled** and click **Save**. Bandwidth requires both rows.

Keep access to **Variables** limited to trusted administrators. The Telnyx API key is visible in the list.

## Add the lookup to incoming calls

1. Open **Dialplan → Inbound Routes** and search for `caller-details`. Edit the rule with **Context** set to `public`, normally at order **10**. Leave **Continue** on so calls still reach their destinations.
2. Open **Rules**. Under **Then**, add an action after the existing action that sets `caller_id_number`. Keep the existing actions in place. If a provider lookup is already present, edit that action instead of adding a second one.
3. Set **Do** to `lua`. Enter the **Arguments** for your provider exactly as shown, including `${uuid}`.

   | Provider | Arguments |
   | --- | --- |
   | Telnyx | `cnam_lookup.lua ${uuid}` |
   | Bandwidth | `cnam_lookup_bandwidth.lua ${uuid}` |

4. Enable the action with the **On** switch, leave **Inline** off, and click **Save**.

## Test or stop provider lookup

Call your business number from an outside number with a known caller name. Check the name on the ringing phone and confirm the call reaches its usual destination. If the provider has no name for the number, the call keeps its original caller ID.

FS PBX reuses successful provider lookups for **90 days**, even if you change providers. To test a new provider, use a number that hasn’t called recently.

To stop provider lookups, return to **Rules**, turn off only the **On** switch for the lookup action, and save. Leave the `caller-details` rule enabled.
