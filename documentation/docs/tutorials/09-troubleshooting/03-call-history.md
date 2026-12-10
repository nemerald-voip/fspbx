---
id: call-history
title: Call History
slug: /troubleshooting/call-history/
sidebar_position: 3
---

# Find out what happened to a call

**Call History** is the list of completed calls you can see in your account. It shows who called, the number they dialed, when the call started, and how it ended. Open an individual call to see its path through the phone system, including where it rang, who answered, or which mailbox it reached.

## Find the caller’s record

Suppose a customer says, “I called Sales yesterday afternoon and left a message.” Ask which number they called from, which number they dialed, and roughly when they called.

1. Open **Applications → Call History** in the account that received the call.
2. Set the date range to include yesterday. Enter the customer’s phone number in **Search**, select **Inbound** under **Direction**, and click **Search**. Leave **Status** open at first so you can see every outcome.
3. Match the **Caller ID Number**, **Dialed Number**, and **Time** to the customer’s report. Under **Actions**, click the magnifying glass (**View details**) on that row. The calls and actions you can see depend on your access.

If you see no match, clear the caller’s number, search by the number they dialed, and widen the date range. This also helps when the customer called from a different phone than the one they gave you.

If you found a nuisance call, you can [block the caller from this row](../05-configuration/22-block-an-unwanted-caller.md). If you need to hear a recorded conversation, see [Record calls for an extension and find the recordings](../05-configuration/23-extension-call-recording.md).

## Follow the call from ringing to voicemail

Read the **Timeline** from top to bottom. Each time beside a step shows how far into the call it happened. For the Sales example, look for the incoming number, the Sales ring group, and then the mailbox or extension that took the call.

- **A person answered.** Look for the answering extension in the timeline and, when shown, **Answered by** at the top. If the call was transferred, continue down the timeline to see where it went next.
- **The call reached voicemail.** Read the mailbox name and the outcome on that step. **The caller left a message** tells you which mailbox to check. The message length appears when available. **The caller did not leave a message** means the caller reached the mailbox without leaving a recording.
- **The outcome is unclear.** If the voicemail step says **Message status unknown**, check the mailbox before telling the caller whether a message was saved.

## Understand the time shown

- **Waiting time** runs from the start of the call to its recorded answer, when one is available.
- **In-call duration** is the time from that answer until the call ends. An automated menu can answer before a person picks up, so use the timeline to see when a person joined.
- **Total duration** covers the whole call, including ringing, waiting, and any transfers that Call History can follow.

For example, if Reception answers, parks a caller for 30 seconds, and Sales picks up, those 30 seconds count toward the call’s total duration. To see how long each person spent connected, open **Status → Extension Statistics**. Time in the park slot adds no talk time to either extension.
