---
id: phone-numbers
title: Phone Numbers
slug: /getting-started/phone-numbers
sidebar_position: 12
---

# Phone Numbers

A **phone number**, also called a **DID** (Direct Inward Dialing number), is the number people dial to reach your business. Your carrier delivers the call to FS PBX. **Dialplan → Phone Numbers** tells FS PBX where to send it.

In this example, calls to the Acme Office main number, `+1 202 555 0100`, ring Reception at extension **100**. Use a number assigned to you by your carrier.

## Before adding the number

- Select the **Tenant (aka Domain)** that owns the number. Confirm that **100** rings when another extension calls it.
- Follow your [carrier's setup guide](/docs/category/trunk-providers/) to send calls for this number to the correct trunk or PBX address. Check the [gateway](11-gateways.md) and any required **Provider IPs**.
- Search **Dialplan → Phone Numbers** for the number. If it's already there, edit that row. When changing a live number, note the current destination so you can restore it if necessary.

## Route a new number to Reception

1. Open **Dialplan → Phone Numbers** and click **Create**.
2. On **Settings**, enter the number in two parts.

   | Field | Example | What to enter |
   | --- | --- | --- |
   | **Country Code** | `1` | The international calling code. |
   | **Phone Number** | `2025550100` | The national number, including the area code. Enter the country code only once. |
   | **Description** | `Acme Office main line` | A label to help you find the number later. |

3. Under **Call routing**, click **Add** if there is no routing row yet.
4. Set **Choose Action** to **Extension**. In **Target**, search for `100` and select Reception.
5. Click **Save**. Find the number in the list and confirm its status is **Enabled**.

Call the public number from a mobile phone using its cellular service. Answer at Reception and check audio in both directions. Dialing **100** internally checks the extension but skips the carrier and incoming number.

## Change where calls go

Create the new destination in the same Tenant first. Edit the phone number, change the existing **Call routing** row, select the new **Target**, and save. For a simple replacement, keep just one routing row.

| What callers should reach | Choose Action | Target |
| --- | --- | --- |
| A team of phones | **Ring Group** | The [Sales ring group](../05-configuration/20-ring-groups.md). |
| A menu such as “Press 1 for Sales” | **Virtual Receptionist** | The [main menu](../05-configuration/19-virtual-receptionists.md). |
| Reception during opening hours and voicemail after closing | **Business Hours** | The [schedule](../05-configuration/18-business-hours.md) with the open and closed destinations. |
| A mailbox without ringing a phone | **Voicemail** | The [mailbox](08-voicemail-basics.md) that should receive the message. |

Repeat the outside call after saving. For a menu, press a key and confirm the right phone rings. For a schedule, check the destination for the current day and time.

To show a caller’s name on the ringing phone, see [Caller Name Lookup (CNAM)](../05-configuration/24-caller-name-lookup.md).

## If the call does not reach Reception

- **The number already exists.** If available, use **Show global** to locate it across Tenants. Confirm ownership before changing an existing number.
- **The call never appears in [Call History](../09-troubleshooting/03-call-history.md).** Check the carrier's call record, the trunk assigned to the number, and the PBX address and port used for delivery. For IP authentication, check every incoming provider address on the gateway.
- **The wrong phone rings.** Compare the number in the call timeline with the saved number. Check the selected Tenant, action and target. If the call reaches **100** and then moves elsewhere, check forwarding and voicemail on **100**.
- **The number is disabled.** Edit it, turn **Status** on and save when ready to receive calls.

To choose the number people see when Reception calls them back, continue to [Setting Up Caller ID](13-setting-up-caller-id.md).
