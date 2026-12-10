---
id: forward-your-calls
title: Forward Your Calls
slug: /configuration/call-forwarding/forward-your-calls/
sidebar_position: 2
---

# Forward your calls when you’re away

**Call forwarding** sends calls for your extension to another destination, such as your mobile or the reception desk. You can send every call there immediately or give your desk phone a chance to answer first.

## Forward all calls from your desk phone

1. From your own extension, dial `*72`. When prompted, enter your mobile number as you would normally dial it and press **#**. Listen for confirmation.
2. Call your extension from a different phone and answer on your mobile.
3. When you return, dial `*73` from your desk phone. Listen for the cancellation message, then call your extension again to check that it rings.

## Send all calls to your mobile from the web

1. Open **Accounts → Extensions**, edit your extension, select **Call Forward**, and turn on **Forward All Calls**.
2. Set **Choose Action** to **External Number**. In **Target**, enter your mobile number as you would dial it from your desk phone.
3. Click **Save**. From another phone, call your *extension*. Your mobile should ring immediately while your desk phone stays quiet. Answer to check that you can hear the caller.

When you return, reopen **Call Forward**, turn off **Forward All Calls**, and click **Save**. Call your extension again to confirm your desk phone rings.

## Send only unanswered calls to Reception

1. Open **Accounts → Extensions**, edit your extension, and select **Call Forward**. Leave **Forward All Calls** off and turn on **When user does not answer the call**.
2. Set **Choose Action** to **Extension** and select the receptionist’s extension as the **Target**. Click **Save**.
3. Call your extension from another phone and let it ring. Reception should ring after your desk phone times out. Call a second time and answer at your desk to confirm you can still take the call yourself.

To stop sending unanswered calls to Reception, turn off **When user does not answer the call** and save. If you want a backup for a busy line or a disconnected desk phone, use the separate **When user is busy** or **When Device Is Not Registered (Internet Outage)** setting. Each has its own destination.

To try several backup numbers in order, such as your desk, then your mobile, then a coworker, use [Call Sequence (Follow Me)](./call-sequence.md).
