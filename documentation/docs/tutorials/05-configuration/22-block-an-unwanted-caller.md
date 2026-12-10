---
id: block-an-unwanted-caller
title: Block an Unwanted Caller
slug: /configuration/block-an-unwanted-caller/
sidebar_position: 22
---

# Block an unwanted caller from Call History

**Call Block** lets you decide what happens the next time a particular caller rings. For example, if a nuisance caller keeps ringing Reception, you can reject calls from that number at Reception while allowing other extensions to receive them.

## Create the rule from a call

1. Open **Applications → Call History** in the account that received the call. Find the incoming call by its time and caller ID number. If you’re viewing calls across accounts, switch to the account’s local view. [Find a call in Call History](../09-troubleshooting/03-call-history.md)
2. Open the row’s action menu and choose **Block caller**. FS PBX fills in the caller’s details. Check **Direction** is **Inbound** and confirm the **Caller ID Number**. To match this number alone, clear **Caller ID Name** if it was filled in.
3. Under **Scope**, choose the Reception extension. Choose **All extensions** only if the block should apply throughout this account. Your access determines which choices appear.
4. Set **Action** to **Reject**, leave **Enabled** on, and add a **Description** you’ll recognize later. Click **Save**.

**Reject** declines the matching call. Choose **Busy** to return a busy signal, or **Voicemail**, if available, to send the caller to a mailbox you select. An outgoing row offers **Block destination**, which controls calls placed *to* that number.

## Check or undo the block

Open **Applications → Call Block** and find the rule by number. Confirm its direction, scope, and enabled status. To try the feature before blocking a real caller, create the rule from a call you placed with your own mobile, then call the same extension again from that mobile.

To allow the caller through again, edit the rule, switch **Enabled** off, and click **Save**. A test call from that number should now follow the extension’s usual route.
