---
id: setting-up-caller-id
title: Setting Up Caller ID
slug: /getting-started/setting-up-caller-id/
sidebar_position: 13
---

# Setting Up Caller ID

Caller ID controls the number FS PBX presents when someone makes an outside call. You can use the company's main number for most extensions and a direct number for someone who needs to receive callbacks personally.

For example, Reception at **100** should present the Acme Office main number, `+12025550100`. Alex at **101** should present a direct line, `+12025550101`. Substitute numbers your carrier authorizes for outgoing calls.

## Set the main company number

1. Select the **Tenant (aka Domain)**. Check that your [phone numbers](12-phone-numbers.md) are enabled in that Tenant.
2. Open **Accounts → Extensions**, edit **100**, and select **Caller ID**.
3. Under **External Caller ID**, choose **Main Company Number**. Read the number shown below it. If it is already correct, skip to step 6.
4. Click **Set up**, **Edit**, or **Turn on**, depending on the current setting. In **Company caller ID**, enter the **Main Company Number** and an optional **Name**, such as `Acme Office`. Use digits with an optional leading `+`. Review the separate emergency settings before saving.
5. Click **Save** in the company window. This change applies immediately to **all extensions in this Tenant that use the company defaults**. Saving also turns on company caller ID if it was off.
6. Back on the extension, leave **Name** blank to use the configured company name, or enter a name for this extension. Click **Save** to keep the extension's choices.

If you see **Managed in Dialplan Manager**, the company settings are shared or customized. Ask the administrator responsible for those rules to check them before making a change that could affect other Tenants.

## Give one extension a direct number

Edit extension **101** and open **Caller ID**. Under **External Caller ID**, select the direct number from the list, enter a **Name** if needed, and save the extension. This changes only **101**. If the number is missing, confirm it is enabled under **Dialplan → Phone Numbers** in this Tenant.

To return **101** to the company default, select **Main Company Number**, clear any extension-specific **Name** you no longer want, and save.

## Check emergency caller ID separately

**Emergency Caller ID** is the callback number used by an emergency route. Confirm with the carrier which number and physical service address are active for each location. Saving a number in FS PBX does not register an address with the carrier.

- For phones that should share a callback number, select **Company Emergency Number** under **Emergency Caller ID**. Use the company window to set that number and review which phones will use it.
- For a phone at a different site, confirm its location with the carrier and select the appropriate emergency number on that extension. Save the extension.

Use your carrier's approved test procedure for each location. For example, [Telnyx describes how to verify the callback number and address](https://support.telnyx.com/en/articles/202612020911-emergency-calling-faq) for its US and Canadian service. Follow your own provider's instructions.

## Verify what the recipient sees

Once [Outbound Routes](14-outbound-routes.md) are ready, call a mobile phone from **100** and **101**. Check the actual numbers in the mobile phone's call details and call each one back. Reception should receive the first callback and Alex the second.

If both calls show the same number, reopen **101** and check its selection, then check whether the carrier overrides outgoing caller ID. A saved contact or the receiving carrier can affect the name displayed. [Caller Name Lookup](../05-configuration/24-caller-name-lookup.md) concerns names on calls coming **into** FS PBX.
