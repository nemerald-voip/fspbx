---
id: ring-groups
title: Ring Groups
slug: /configuration/ring-groups/
sidebar_position: 20
---

# Ring several phones with a Ring Group

A **Ring Group** gives a team one extension that rings several phones. The first person to answer takes the call. You choose which phones ring, when each one starts, and where the caller goes if nobody answers.

Suppose two people answer Sales calls. You can ring both desks together, or give the first desk a chance to answer before the second one rings. Both setups use **Advanced**, the default and recommended **Call Distribution** strategy.

## Create the Sales group

1. Select the account that owns the Sales phones. Open **Applications → Ring Groups** and click **Create**.
2. Set the **Name** to `Sales`, choose an unused **Extension** for the group, and click **Save**. The group opens for editing.
3. On **Settings**, leave **Call Distribution** set to **Advanced**. Under **Members**, use **Add Member(s)** to select both Sales extensions.

## Choose when each phone rings

**Delay** is the number of seconds from the start of group ringing until a particular phone starts to ring. **Ring for** is how long that phone rings once it starts. For sequential ringing, keep **Advanced** selected and set each later member’s delay to the time you want their phone to start.

| How Sales wants to answer | First desk | Second desk |
| --- | --- | --- |
| Either person can answer from the start | Delay **0s**, Ring for **20s** | Delay **0s**, Ring for **20s** |
| Try the first desk, then the second | Delay **0s**, Ring for **15s** | Delay **15s**, Ring for **15s** |
| Let the second desk join after 10 seconds while the first keeps ringing | Delay **0s**, Ring for **20s** | Delay **10s**, Ring for **10s** |

## Send unanswered calls to voicemail

On **Settings**, find **When no one in ring group answers**. Set **Choose Action** to **Voicemail**, select the mailbox that should receive Sales messages as the **Target**, and click **Save**. Choose a mailbox your team checks. [Set up and test a mailbox](../04-getting-started/06-voicemail-basics.md)

## Test the group and send callers to it

1. From another extension in the account, dial the Sales group’s extension. Check when each desk starts ringing. Answer on one desk and confirm the other stops ringing.
2. Call again and let both phones ring out. Leave a short message and check that it arrives in the mailbox you selected.
3. To route a dedicated Sales number to the group, edit it in **Dialplan → Phone Numbers**. Under **Call routing**, choose **Ring Group**, select **Sales** as the **Target**, and save. Call the number from an outside phone.

If Sales is a choice on your main menu, assign the **Sales** ring group to that menu key. Callers can then press **1** to ring the team. [Set up a Virtual Receptionist](./19-virtual-receptionists.md)
