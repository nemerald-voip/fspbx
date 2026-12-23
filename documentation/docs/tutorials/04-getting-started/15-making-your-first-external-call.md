---
id: making-your-first-external-call
title: Making Your First External Call
slug: /getting-started/making-your-first-external-call/
sidebar_position: 15
---

# Making Your First External Call

Use one extension and a mobile phone to check both directions of calling. By the end of this test, Reception will be able to call out and a customer will be able to call the displayed number back.

## Prepare the two phones

Use extension **100** in the **Acme Office** Tenant and a mobile phone on its normal cellular service. Substitute your own extension and business number throughout.

- Call **100** from another [registered extension](07-understanding-registrations.md). Check that Reception answers and both people can hear.
- Confirm that your carrier sends the main number to this PBX and the [gateway](11-gateways.md) is running.
- Route the [main phone number](12-phone-numbers.md) to **100** and select it as Reception's [external caller ID](13-setting-up-caller-id.md).
- Check that an [outbound route](14-outbound-routes.md) matches the way you dial the mobile number.

If a main number already serves customers, use a spare number or test the existing destination without changing live routing.

## Call out from Reception

1. From **100**, dial the mobile number exactly as a user would. Use an ordinary number you control.
2. On the mobile phone, look at the incoming number. If a saved contact appears, open the call details to see the actual digits.
3. Answer. Say a few words in each direction. Put the call on hold at Reception, resume it and check that audio returns.
4. Hang up. Confirm the mobile phone recorded the expected business number.

## Call back from the mobile phone

1. Tap the number in the mobile phone's recent calls. This tests whether customers can reach you at the number you presented.
2. Check that Reception rings and shows the mobile caller's number. Answer and check two-way audio again.
3. If the line should take messages, call again and let it ring. Leave a short message and [play it back](08-voicemail-basics.md). If you use a menu, press a key and check the destination instead.

If the published business number differs from the outgoing caller ID, call it separately as well.

## Find both calls in FS PBX

Open **Applications → Call History** in the same Tenant. Search for the mobile number and today's date. Look for one **Outbound** call and one **Inbound** call at the test times. Open **View details** on the incoming call to see [where it went](../09-troubleshooting/03-call-history.md).

| Symptom | Where to start |
| --- | --- |
| Internal calls work but the mobile phone never rings | Check the route's pattern, prefix and gateway. Compare the dialed number with the carrier's call record. |
| The mobile phone displays an unexpected number | Check **Extensions → Caller ID**, then ask whether the carrier replaces the caller ID. |
| Calling back never reaches the PBX | Check which trunk receives that number in the carrier portal. Verify the inbound address, port and **Provider IPs**. |
| Calling back reaches the wrong destination | Check **Phone Numbers → Call routing** and follow the incoming call timeline. |
| The call connects but one side is silent | Review [Network Addresses](02-network-settings.md#test-real-calls) and the audio path through the firewall. |

Repeat the test for each outside line you plan to use, then complete [Before Going Live](16-before-going-live.md).
