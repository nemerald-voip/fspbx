---
id: virtual-receptionists
title: Virtual Receptionists
slug: /configuration/virtual-receptionists/
sidebar_position: 19
---

# Set up a Virtual Receptionist for your main number

A **Virtual Receptionist** is a phone menu, also called an auto-attendant or IVR. It answers a call, plays a greeting, and sends the caller to the destination they choose on their keypad. For example, callers to your main number can press **1** for Sales or **0** for Reception.

For this example, you’ll need a Sales extension, a Reception extension, and an enabled Reception mailbox in the same account. The menu also gets its own extension so you can try it before sending customers to it.

## Create the menu and greeting

1. In the account that owns the main number, open **Applications → Virtual Receptionists** and click **Create**.
2. Enter `Main Menu` as the **Name**, choose an unused **Extension**, and click **Save**. The menu opens for editing.
3. In **Settings → Audio Prompt**, use **Select Prompt** to choose your greeting. To add a recording, click the **+** beside the prompt, choose **Upload**, select your audio file, and click **Upload**. You can use a WAV, MP3, or M4A file.
4. Play the selected prompt and check that the words match the keys you plan to set. For example, “Thank you for calling. For Sales, press 1. For Reception, press 0.” Click **Save**.

## Give each key a destination

1. Reopen **Main Menu**, select **Keys**, click **Add new key**, and enter `1` in **Key**. Set **Action** to **Extension**, select your Sales extension as the **Target**, and click **Save**.
2. Add key `0` the same way, choosing the Reception extension as its target.

If several people answer Sales calls, use **Ring Group** as the action for key `1` and select the Sales group. [Set up a Sales ring group](./20-ring-groups.md)

## Help callers who don’t make a selection

In **Settings → No Input / Invalid Input**, set **Attempts Allowed** to `2`. Under **After Max Attempts, Route To**, choose **Voicemail**, select the Reception mailbox as the **Target**, and save. A caller who stays silent or keeps pressing an unassigned key can then leave a message.

To give callers more time to respond, reopen **Main Menu**, select **Advanced**, change **Input Timeout (seconds)**, and save. This sets how long the menu waits for input on each attempt.

## Test and connect the main number

1. From a phone in the same account, dial the menu’s extension. Press **1** and confirm Sales rings. Call again and press **0** to check Reception.
2. Call again and let both attempts pass without pressing a key. Confirm you hear the Reception mailbox greeting. Repeat with an unassigned digit to check the invalid-input route.
3. To play the menu all day, open **Dialplan → Phone Numbers**, edit the main number, and under **Call routing** set **Choose Action** to **Virtual Receptionist** and **Target** to **Main Menu**. Save and call the public number from an outside phone.

If the main number already goes to **Business Hours**, keep the number pointed at that schedule. Select **Main Menu** for its open hours so the existing closed-hours and holiday destinations still take effect. [Set up Business Hours](./18-business-hours.md)
