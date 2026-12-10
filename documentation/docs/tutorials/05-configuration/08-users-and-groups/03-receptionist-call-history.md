---
id: receptionist-call-history
title: Give a Receptionist Access to Call History
slug: /configuration/users-and-groups/receptionist-call-history/
sidebar_position: 3
---

# Give a receptionist access to Call History

A **permission group** gives its members a set of abilities in FS PBX. Suppose your receptionist can already sign in and see their own calls, but customers also ask about calls to Sales. You can give them access to the account’s call records and timelines by adding them to a group for that purpose. Their usual sign-in and existing group memberships still apply.

## Create a group for the account

1. Switch to the receptionist’s account and open **Advanced → Group Manager**. You’ll need permission to create groups, assign permissions, and add members. A delegated administrator can grant permissions they hold.
2. Click **Create**. Enter `Reception Call History` as the **Name**. Under **Account Name**, select the account where the receptionist works.
3. Choose **Level** `10` for this example and click **Save**. You’ll choose the group’s actual Call History permissions in the next step.

## Grant access to the call list and timeline

On the new group’s row, click **Permissions**. Use **Search permissions** to find each name below. Turn on its individual switch if it is unassigned. Each switch saves the change.

| Search for | What it lets the receptionist do |
| --- | --- |
| `xml_cdr_view` | Open **Applications → Call History**. |
| `xml_cdr_view_all_records` | Find calls to other extensions in the account, including Sales. |
| `xml_cdr_details` | Open **View details** and read the timeline for a call. |

These are the three permissions to add for this example. Recording playback and the **Show global** view are separate permissions. The receptionist’s other groups also contribute to their access.

## Add the receptionist and check their view

1. Click **Members**. Under **Add member**, select the receptionist’s existing FS PBX user and click **Add**. If they only have a phone extension, create their web user first. [Users and extensions](../../04-getting-started/08-users.md)
2. Have the receptionist sign out and sign back in with their own login. Open **Applications → Call History** and search for a known call to Sales using its date and caller number.
3. Open the magnifying glass on the matching row. Seeing both the Sales call and its timeline confirms that the receptionist can answer questions about calls beyond their own extension. [Read a call timeline](../../09-troubleshooting/03-call-history.md)

When someone stops covering Reception, open the group’s **Members** list, select that user, and click **Remove**. This removes their membership in this group. If they still have the same access after signing in again, check their other groups.
