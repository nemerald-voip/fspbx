---
id: outbound-routes
title: Outbound Routes
slug: /getting-started/outbound-routes/
sidebar_position: 14
---

# Outbound Routes

An **outbound route** chooses a gateway for the number someone dials and controls which digits the carrier receives. A phone can call another extension without an outbound route. To call a mobile phone, you need a route that matches how your users dial.

This example sets up **Acme Office** to dial North American numbers through one SIP carrier. The carrier in this example expects `+1` followed by ten digits. Check the required format with your own carrier first.

## Create a route for one Tenant

1. Select **Acme Office**. Check that its [gateway](11-gateways.md) is running and extension **100** has an authorized [external caller ID](13-setting-up-caller-id.md).
2. Open **Dialplan → Outbound Routes**. Check for a route that already covers these calls, including any shared routes. Click **Create** if you need a new one. The default menu shows this page to superadmins.
3. On **Route**, fill in the following fields.

   | Field | Value for this example |
   | --- | --- |
   | **Name** | `Acme outbound` |
   | **Gateway** | Select the carrier connection you set up for Acme Office. |
   | **Common Pattern** | Select **North America** once. |
   | **Dialplan Expression** | Keep the expression inserted by the pattern. |
   | **Prefix Number** | Enter `+1` for this carrier. See the examples below for other formats. |
   | **Alternate Gateway 1** and **Alternate Gateway 2** | Leave blank for a single carrier connection. |

4. Open **Advanced**. For a route just for Acme Office, select `acme.example.com` in both **Domain** and **Context**. Use your Tenant's actual domain name. Some installations start with **Global** selected. If **Domain** is hidden and you're unsure of the scope, have a superadmin check it before creating the route.
5. Return to **Route**, click **Create**, and look for the new entry under **Outbound Routes**. Check that it is enabled. The example name appears as `Acme outbound - NANP`.

**Common Pattern** adds a line each time you pick an option. To change your selection, remove the unwanted line from **Dialplan Expression**. Each distinct line creates a separate route with the same gateway and prefix settings.

## Choose the format your carrier expects

The pattern determines which part of the dialed number to keep. **Prefix Number** adds characters to the front of that result. It doesn't require users to dial an extra digit.

With **North America**, dialing `2025550101`, `12025550101` or `+12025550101` gives the same ten digits before the prefix is applied.

| Carrier expects | Prefix Number | Number sent to the gateway |
| --- | --- | --- |
| Ten digits | Leave blank | `2025550101` |
| Country code and ten digits | `1` | `12025550101` |
| International format with a plus | `+1` | `+12025550101` |

For a different dialing plan, choose a pattern that fits it. For example, **E.164 international** matches a number beginning with `+` and keeps the digits. Set **Prefix Number** to `+` if the carrier needs that sign. With **00 international** or **011 international**, the access digits are removed before the prefix is added.

Only add international calling if the Tenant needs it. Check for overlapping patterns before adding a second route. For example, **North America** and **10 digit** can both match the same call. Review **Advanced → Order** if several routes could handle the number. Lower order values are checked first within the same context.

## Add a backup gateway

If a second gateway can carry the same calls, choose it in **Alternate Gateway 1** when creating the route. A third connection can go in **Alternate Gateway 2**. FS PBX can try them in that order when a previous attempt fails. Confirm each accepts the same number format and caller ID.

## Plan emergency calling separately

The **North America** pattern does not cover short emergency numbers. Where your carrier supports it, create a separate route using **911 / 933** and the carrier's designated gateway. Keep the supplied expression unchanged so this route uses [Emergency Caller ID](13-setting-up-caller-id.md#check-emergency-caller-id-separately). Confirm the required dialing format with the carrier. Do not carry the example `+1` prefix over to this route.

Use the test procedure approved for your location and provider. For a live US 911 test, [arrange it with the local 911 center in advance](https://www.911.gov/calling-911/frequently-asked-questions/) through its non-emergency number.

## Test the route

From **100**, call a regular outside number you can answer. Verify the displayed caller ID and audio both ways. If the carrier rejects the call, compare the number it received with the table above and check the caller ID authorized on that gateway. Continue with [Making Your First External Call](15-making-your-first-external-call.md) to test the return call.
