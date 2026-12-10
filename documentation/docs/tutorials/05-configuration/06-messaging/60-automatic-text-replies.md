---
id: automatic-text-replies
title: Automatic Text Replies
slug: /configuration/messaging/automatic-text-replies/
sidebar_position: 60
---

# Set up automatic text replies for a business number

**Auto-replies** send a text from your business number when a customer messages it. You can welcome someone the first time they write, answer a keyword such as `HOURS`, or acknowledge every incoming message. Each number can have its own replies.

Use an enabled number that can already send and receive texts in FS PBX. Auto-replies are available for numbers that deliver incoming messages to members. If the number uses webhook delivery, or an account-wide message webhook is configured, the **Auto-replies** action is unavailable. [Messaging overview](./01-messaging-overview.md)

## Add a welcome message and an hours reply

1. Open **Advanced → Message Settings** in the account that owns the number. On that number’s row, click **Auto-replies** and turn on **Enable auto-replies**.
2. In the first rule, set **Reply when** to **Keyword received**. In **Keywords**, type `HOURS` and press **Enter**. In **Reply message**, enter your hours, for example, “We’re open Monday through Friday, 9 AM to 5 PM Eastern.”
3. Click **Add auto-reply** and choose **First incoming message**. Enter a welcome such as “Thanks for texting Lakeside Office. Our team will reply here. Text HOURS for our opening times.”
4. Leave both rules **Enabled** and click **Save**.

## What the customer receives

FS PBX sends one automatic reply per incoming message. A matching **Keyword received** rule takes priority over **First incoming message**. **Every incoming message**, if configured, is the fallback.

| What the customer texts | What happens with the two rules above |
| --- | --- |
| `Hello` as their first text to this number | They receive the welcome. |
| `hours`, even as their first text | They receive the opening times. The keyword matches regardless of capitalization. |
| `What are your hours?` after their first text | Neither rule replies. A keyword matches the whole message. Your team can answer normally. |

**First incoming message** uses the sender’s incoming history for this business number. If that history was deleted, the sender can qualify for the welcome again. When opt-out handling is enabled, an opt-out confirmation takes priority, and an opted-out sender won’t receive these ordinary auto-replies. For an incoming group text, the automatic reply goes directly to the sender.

## Test or pause the replies

From a mobile number with no previous incoming messages to this business number, text `Hello`. Check that you receive the welcome. Then text `HOURS` and check that you receive only the opening times.

To pause just the hours reply, reopen **Auto-replies**, switch off **Enabled** on the keyword rule, and save. To pause all automatic replies on that business number, switch off **Enable auto-replies** and save.
