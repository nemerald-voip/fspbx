---
id: extension-call-recording
title: Extension Call Recording
slug: /configuration/extension-call-recording/
sidebar_position: 23
---

# Record calls for an extension and find the recordings

**Extension call recording** automatically saves audio when the extension connects on a call of a type you choose. For example, you can record incoming customer calls to Sales and find each recording beside its call in **Call History**.

## Choose which calls to record

1. Open **Accounts → Extensions** in the account that owns the Sales extension. Edit the extension and open **Basic Info**.
2. Turn on **Record Calls**. Under **Record**, choose **Inbound** for this example, then click **Save**.

| Choose | Calls the extension will record |
| --- | --- |
| **Inbound** | Calls coming in from outside the PBX, such as a customer calling Sales. |
| **Outbound** | Calls placed to an outside number, such as Sales calling a customer back. |
| **Local** | Internal calls, such as one extension calling another. |
| **All** | Inbound, outbound, and local calls. |

## Make a test call and play it back

1. From a mobile or other outside phone, call a business number that reaches Sales. Answer on the Sales extension, speak a short test phrase, and hang up.
2. Open **Applications → Call History**. Set the date range to include today, search for the mobile number, and match the time of the test call.
3. In the **Rec** column, click the **play** button. Listen for the test phrase. You can also open **View details** on the row and choose **Play recording** when available. [Find a call in Call History](../09-troubleshooting/03-call-history.md)

If you can see the call but can’t play it, check that Sales answered and that the call matched the mode you selected. Calling Sales from a coworker’s extension tests **Local** recording. If another user can play the same recording, ask your administrator about your playback access.

To stop this extension from requesting recordings on future calls, turn off **Record Calls** and save. An existing recording stays with its call. Another extension or a call-routing rule can also record a call.
